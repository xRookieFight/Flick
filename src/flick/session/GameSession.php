<?php

/*
 * Flick, Java Edition support for AquaRelay
 * Copyright (C) 2026 xRookieFight
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, version 3.
 */

declare(strict_types=1);

namespace flick\session;

use flick\bedrock\BedrockClient;
use flick\bedrock\BedrockPacketListener;
use flick\protocol\JavaProtocol;
use flick\protocol\PacketReader;
use flick\protocol\PacketWriter;
use flick\world\ChunkDecodeException;
use flick\world\ChunkTranslator;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\ChunkRadiusUpdatedPacket;
use pocketmine\network\mcpe\protocol\CorrectPlayerMovePredictionPacket;
use pocketmine\network\mcpe\protocol\DataPacket;
use pocketmine\network\mcpe\protocol\InventoryTransactionPacket;
use pocketmine\network\mcpe\protocol\LevelChunkPacket;
use pocketmine\network\mcpe\protocol\MovePlayerPacket;
use pocketmine\network\mcpe\protocol\NetworkChunkPublisherUpdatePacket;
use pocketmine\network\mcpe\protocol\PlayStatusPacket;
use pocketmine\network\mcpe\protocol\RequestChunkRadiusPacket;
use pocketmine\network\mcpe\protocol\SetLocalPlayerAsInitializedPacket;
use pocketmine\network\mcpe\protocol\SetPlayerGameTypePacket;
use pocketmine\network\mcpe\protocol\StartGamePacket;
use pocketmine\network\mcpe\protocol\types\BlockPosition;
use pocketmine\network\mcpe\protocol\types\GameMode;
use pocketmine\network\mcpe\protocol\types\inventory\HandSlot;
use pocketmine\network\mcpe\protocol\types\inventory\ItemStack;
use pocketmine\network\mcpe\protocol\types\inventory\ItemStackWrapper;
use pocketmine\network\mcpe\protocol\types\inventory\PredictedResult;
use pocketmine\network\mcpe\protocol\types\inventory\TriggerType;
use pocketmine\network\mcpe\protocol\types\inventory\UseItemTransactionData;
use pocketmine\network\mcpe\protocol\types\PlayerAction;
use pocketmine\network\mcpe\protocol\types\PlayerBlockAction;
use pocketmine\network\mcpe\protocol\UpdateBlockPacket;
use function floor;
use function max;
use function min;

/**
 * Translates between one Java player and their Bedrock session once the Java login is done.
 */
final class GameSession implements BedrockPacketListener
{
	/** Bedrock positions of players are at eye height, Java ones at the feet. */
	public const EYE_HEIGHT = 1.62;
	private const MAX_CHUNK_RADIUS = 28;

	private const JAVA_FLYING = 0x02;
	private const JAVA_ON_GROUND = 0x01;
	private const JAVA_HORIZONTAL_COLLISION = 0x02;

	private const ACTION_START_DESTROY = 0;
	private const ACTION_ABORT_DESTROY = 1;
	private const ACTION_STOP_DESTROY = 2;

	private const COMMAND_START_SPRINTING = 1;
	private const COMMAND_STOP_SPRINTING = 2;

	private const GAME_EVENT_CHANGE_GAME_MODE = 3;
	private const GAME_EVENT_LEVEL_CHUNKS_LOAD_START = 13;

	private BedrockClient $client;
	private ?StartGamePacket $startGame = null;
	private bool $playing = false;
	private bool $spawned = false;
	private int $javaEntityId = 1;
	private int $teleportId = 0;
	private bool $awaitingTeleport = false;
	private MovementState $movement;
	private int $dimension = 0;
	private int $gameMode = 0;
	private int $hotbarSlot = 0;
	private ChunkTranslator $chunks;
	/** @var string[] play packets that arrived while the client was still configuring */
	private array $pending = [];
	/** @var int[] block change sequences to acknowledge once the matching input went out */
	private array $blockAcks = [];
	private ?int $chunkCenterX = null;
	private ?int $chunkCenterZ = null;

	public function __construct(private readonly JavaSession $session)
	{
		$this->movement = new MovementState(Vector3::zero());
	}

	public function getSession() : JavaSession
	{
		return $this->session;
	}

	public function getClient() : BedrockClient
	{
		return $this->client;
	}

	public function connect() : void
	{
		$plugin = $this->session->getPlugin();
		$this->client = new BedrockClient(
			$plugin->getServer(),
			$this,
			$plugin->getBedrockProtocol(),
			$plugin->getBedrockName($this->session->getUsername()),
			$this->session->getUuid() ?? throw new \LogicException('Not logged in'),
			$this->session->getIp(),
			$this->session->getPort(),
			$this->session->getServerAddress(),
			null,
			false
		);
		$this->client->connect();
	}

	public function onBedrockPacket(DataPacket $packet) : void
	{
		if ($packet instanceof StartGamePacket) {
			$this->onStartGame($packet);

			return;
		}
		if ($packet instanceof PlayStatusPacket && $packet->status === PlayStatusPacket::PLAYER_SPAWN && !$this->spawned) {
			$this->spawned = true;
			$this->client->sendPacket(SetLocalPlayerAsInitializedPacket::create($this->startGame?->actorRuntimeId ?? 0));
			if ($this->playing) {
				$this->teleport();
			}

			return;
		}
		if ($this->startGame === null) {
			return;
		}
		match (true) {
			$packet instanceof LevelChunkPacket => $this->onLevelChunk($packet),
			$packet instanceof UpdateBlockPacket => $this->onUpdateBlock($packet),
			$packet instanceof NetworkChunkPublisherUpdatePacket => $this->setChunkCenter($packet->blockPosition->getX() >> 4, $packet->blockPosition->getZ() >> 4),
			$packet instanceof ChunkRadiusUpdatedPacket => $this->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_SET_CHUNK_CACHE_RADIUS))->varInt($packet->radius)->getData()),
			$packet instanceof MovePlayerPacket => $this->onMovePlayer($packet),
			$packet instanceof CorrectPlayerMovePredictionPacket => $this->moveTo($packet->getPosition()->subtract(0, self::EYE_HEIGHT, 0), $this->movement->yaw, $this->movement->pitch),
			$packet instanceof SetPlayerGameTypePacket => $this->setGameMode(self::toJavaGameMode($packet->gamemode)),
			default => null,
		};
	}

	private function onLevelChunk(LevelChunkPacket $packet) : void
	{
		if ($packet->isClientSubChunkRequestEnabled() || $packet->isCacheEnabled() || $packet->getDimensionId() !== $this->dimension) {
			$this->session->getPlugin()->getLogger()->debug('[Flick] Skipping a chunk the server sent in a form we do not read');

			return;
		}
		$position = $packet->getChunkPosition();
		try {
			$data = $this->chunks->translate($position->getX(), $position->getZ(), $this->dimension, $packet->getSubChunkCount(), $packet->getExtraPayload());
		} catch (ChunkDecodeException $e) {
			$this->session->getPlugin()->getLogger()->debug("[Flick] Bad chunk {$position->getX()} {$position->getZ()}: {$e->getMessage()}");

			return;
		}
		$this->sendPlay($data);
	}

	private function onUpdateBlock(UpdateBlockPacket $packet) : void
	{
		if ($packet->dataLayerId !== UpdateBlockPacket::DATA_LAYER_NORMAL) {
			return;
		}
		$blocks = $this->session->getPlugin()->getBlockMapper();
		$state = $this->startGame?->blockNetworkIdsAreHashes ? $blocks->toJavaByHash($packet->blockRuntimeId) : $blocks->toJavaByRuntimeId($packet->blockRuntimeId);
		$position = $packet->blockPosition;
		$this->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_BLOCK_UPDATE))
			->position($position->getX(), $position->getY(), $position->getZ())
			->varInt($state)
			->getData());
	}

	private function onMovePlayer(MovePlayerPacket $packet) : void
	{
		if ($packet->actorRuntimeId !== $this->startGame?->actorRuntimeId) {
			return;
		}
		$this->moveTo($packet->position->subtract(0, self::EYE_HEIGHT, 0), $packet->yaw, $packet->pitch);
	}

	private function moveTo(Vector3 $position, float $yaw, float $pitch) : void
	{
		$this->movement->teleport($position);
		$this->movement->yaw = $yaw;
		$this->movement->pitch = $pitch;
		if ($this->playing && $this->spawned) {
			$this->teleport();
		}
	}

	private function setGameMode(int $gameMode) : void
	{
		$this->gameMode = $gameMode;
		if ($this->playing) {
			$this->session->send((new PacketWriter(JavaProtocol::PLAY_C_GAME_EVENT))->byte(self::GAME_EVENT_CHANGE_GAME_MODE)->float($gameMode));
			$this->sendAbilities();
		}
	}

	private function setChunkCenter(int $x, int $z) : void
	{
		if ($x === $this->chunkCenterX && $z === $this->chunkCenterZ) {
			return;
		}
		$this->chunkCenterX = $x;
		$this->chunkCenterZ = $z;
		$this->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_SET_CHUNK_CACHE_CENTER))->varInt($x)->varInt($z)->getData());
	}

	/**
	 * Play packets can't go out during configuration, those wait for onPlayStarted.
	 */
	private function sendPlay(string $data) : void
	{
		if ($this->playing) {
			$this->session->sendRaw($data);
		} else {
			$this->pending[] = $data;
		}
	}

	private function onStartGame(StartGamePacket $packet) : void
	{
		if ($this->startGame !== null) {
			// the proxy sends the StartGame of every backend, after a transfer this is a dimension change for us
			return;
		}
		$this->startGame = $packet;
		$this->movement = new MovementState($packet->playerPosition->subtract(0, self::EYE_HEIGHT, 0));
		$this->movement->yaw = $packet->yaw;
		$this->movement->pitch = $packet->pitch;
		$this->dimension = $packet->levelSettings->spawnSettings->getDimension();
		$this->gameMode = self::toJavaGameMode($packet->playerGamemode);
		$plugin = $this->session->getPlugin();
		$this->chunks = new ChunkTranslator($plugin->getBlockMapper(), $plugin->getBiomeMapper(), $plugin->getRegistries(), $packet->blockNetworkIdsAreHashes);
		$this->updateChunkCenter();

		$this->requestChunkRadius();
		$this->session->finishConfiguration();
	}

	private function updateChunkCenter() : void
	{
		$this->setChunkCenter((int) floor($this->movement->position->x) >> 4, (int) floor($this->movement->position->z) >> 4);
	}

	public function onPlayStarted() : void
	{
		$startGame = $this->startGame;
		if ($startGame === null || $this->playing) {
			return;
		}
		$this->playing = true;
		$plugin = $this->session->getPlugin();
		$registries = $plugin->getRegistries();
		$dimensionKey = JavaRegistries::DIMENSIONS[$this->dimension] ?? JavaRegistries::DIMENSIONS[0];

		$this->session->send((new PacketWriter(JavaProtocol::PLAY_C_LOGIN))
			->int($this->javaEntityId)
			->bool($startGame->levelSettings->hardcore)
			->stringArray(JavaRegistries::DIMENSIONS)
			->varInt($plugin->getServer()->getMaxPlayers())
			->varInt($this->session->getViewDistance())
			->varInt($startGame->levelSettings->serverChunkTickRadius)
			->bool(false)
			->bool(true)
			->bool(false)
			->varInt($registries->getDimensionTypeId($dimensionKey))
			->string($dimensionKey)
			->long(0)
			->byte($this->gameMode)
			->byte(-1)
			->bool(false)
			->bool(false)
			->bool(false)
			->varInt(0)
			->varInt(63)
			->bool(false)
			->bool(false));

		$this->sendAbilities();
		$this->session->send((new PacketWriter(JavaProtocol::PLAY_C_GAME_EVENT))->byte(self::GAME_EVENT_LEVEL_CHUNKS_LOAD_START)->float(0));
		foreach ($this->pending as $data) {
			$this->session->sendRaw($data);
		}
		$this->pending = [];
		// the Java client sits on the loading screen until it gets a position, hold that back until Bedrock spawned us
		if ($this->spawned) {
			$this->teleport();
		}
	}

	private function sendAbilities() : void
	{
		$flags = match ($this->gameMode) {
			1 => 0x01 | 0x04 | 0x08,
			3 => 0x01 | 0x02 | 0x04,
			default => 0,
		};
		$this->movement->flying = ($flags & self::JAVA_FLYING) !== 0 || ($this->movement->flying && ($flags & 0x04) !== 0);
		$this->session->send((new PacketWriter(JavaProtocol::PLAY_C_PLAYER_ABILITIES))->byte($flags)->float(0.05)->float(0.1));
	}

	/**
	 * Puts the client where we think it is, it answers with ACCEPT_TELEPORTATION.
	 */
	public function teleport() : void
	{
		$position = $this->movement->position;
		$this->awaitingTeleport = true;
		$this->session->send((new PacketWriter(JavaProtocol::PLAY_C_PLAYER_POSITION))
			->varInt(++$this->teleportId)
			->double($position->x)
			->double($position->y)
			->double($position->z)
			->double(0)->double(0)->double(0)
			->float($this->movement->yaw)
			->float($this->movement->pitch)
			->int(0));
		$this->updateChunkCenter();
	}

	public function onViewDistanceChanged() : void
	{
		if ($this->startGame !== null) {
			$this->requestChunkRadius();
		}
	}

	private function requestChunkRadius() : void
	{
		$radius = max(2, min(self::MAX_CHUNK_RADIUS, $this->session->getViewDistance()));
		$this->client->sendPacket(RequestChunkRadiusPacket::create($radius, self::MAX_CHUNK_RADIUS));
	}

	public function handleJavaPacket(int $id, PacketReader $in) : void
	{
		if (!$this->playing || !$this->spawned) {
			return;
		}
		switch ($id) {
			case JavaProtocol::PLAY_S_ACCEPT_TELEPORTATION:
				if ($in->varInt() === $this->teleportId) {
					$this->awaitingTeleport = false;
				}
				break;
			case JavaProtocol::PLAY_S_MOVE_PLAYER_POS:
				$this->onMove(new Vector3($in->double(), $in->double(), $in->double()), null, null, $in->byte());
				break;
			case JavaProtocol::PLAY_S_MOVE_PLAYER_POS_ROT:
				$this->onMove(new Vector3($in->double(), $in->double(), $in->double()), $in->float(), $in->float(), $in->byte());
				break;
			case JavaProtocol::PLAY_S_MOVE_PLAYER_ROT:
				$this->onMove(null, $in->float(), $in->float(), $in->byte());
				break;
			case JavaProtocol::PLAY_S_MOVE_PLAYER_STATUS_ONLY:
				$this->onMove(null, null, null, $in->byte());
				break;
			case JavaProtocol::PLAY_S_PLAYER_INPUT:
				$this->movement->input = $in->byte();
				break;
			case JavaProtocol::PLAY_S_PLAYER_COMMAND:
				$in->varInt();
				match ($in->varInt()) {
					self::COMMAND_START_SPRINTING => $this->movement->sprinting = true,
					self::COMMAND_STOP_SPRINTING => $this->movement->sprinting = false,
					default => null,
				};
				break;
			case JavaProtocol::PLAY_S_PLAYER_ABILITIES:
				$this->movement->flying = ($in->byte() & self::JAVA_FLYING) !== 0;
				break;
			case JavaProtocol::PLAY_S_SET_CARRIED_ITEM:
				$slot = $in->short();
				if ($slot >= 0 && $slot < 9) {
					$this->hotbarSlot = $slot;
				}
				break;
			case JavaProtocol::PLAY_S_PLAYER_ACTION:
				$this->onPlayerAction($in->varInt(), $in->position(), $in->byte(), $in->varInt());
				break;
			case JavaProtocol::PLAY_S_USE_ITEM_ON:
				$this->onUseItemOn($in);
				break;
			case JavaProtocol::PLAY_S_USE_ITEM:
				$in->varInt();
				$sequence = $in->varInt();
				$this->sendUseItem(UseItemTransactionData::ACTION_CLICK_AIR, new BlockPosition(0, 0, 0), -1, Vector3::zero());
				$this->blockAcks[] = $sequence;
				break;
		}
	}

	private function onMove(?Vector3 $position, ?float $yaw, ?float $pitch, int $flags) : void
	{
		$this->movement->onGround = ($flags & self::JAVA_ON_GROUND) !== 0;
		$this->movement->horizontalCollision = ($flags & self::JAVA_HORIZONTAL_COLLISION) !== 0;
		if ($this->awaitingTeleport) {
			return;
		}
		if ($yaw !== null && $pitch !== null) {
			$this->movement->yaw = $yaw;
			$this->movement->pitch = $pitch;
		}
		if ($position !== null) {
			$this->movement->position = $position;
			$this->updateChunkCenter();
		}
	}

	/**
	 * @param array{int, int, int} $position
	 */
	private function onPlayerAction(int $action, array $position, int $face, int $sequence) : void
	{
		$block = new BlockPosition(...$position);
		switch ($action) {
			case self::ACTION_START_DESTROY:
				$this->movement->addBlockAction(new PlayerBlockAction(PlayerAction::START_BREAK, $block, $face));
				if ($this->gameMode === 1) {
					$this->movement->addBlockAction(new PlayerBlockAction(PlayerAction::PREDICT_DESTROY_BLOCK, $block, $face));
				}
				break;
			case self::ACTION_ABORT_DESTROY:
				$this->movement->addBlockAction(new PlayerBlockAction(PlayerAction::ABORT_BREAK, $block, $face));
				break;
			case self::ACTION_STOP_DESTROY:
				$this->movement->addBlockAction(new PlayerBlockAction(PlayerAction::PREDICT_DESTROY_BLOCK, $block, $face));
				break;
			default:
				return;
		}
		$this->blockAcks[] = $sequence;
	}

	private function onUseItemOn(PacketReader $in) : void
	{
		$in->varInt();
		$block = new BlockPosition(...$in->position());
		$face = $in->varInt();
		$click = new Vector3($in->float(), $in->float(), $in->float());
		$in->bool();
		$in->bool();
		$sequence = $in->varInt();
		$this->sendUseItem(UseItemTransactionData::ACTION_CLICK_BLOCK, $block, $face, $click);
		$this->blockAcks[] = $sequence;
	}

	private function sendUseItem(int $action, BlockPosition $block, int $face, Vector3 $click) : void
	{
		// keep the movement in order with the click, the server checks reach against our last position
		$this->client->sendPacket($this->movement->build());
		$this->client->sendPacket(InventoryTransactionPacket::create(0, null, UseItemTransactionData::new(
			[],
			$action,
			TriggerType::PLAYER_INPUT,
			$block,
			$face,
			$this->hotbarSlot,
			HandSlot::MAINHAND,
			ItemStackWrapper::legacy(ItemStack::null()),
			$this->movement->position->add(0, self::EYE_HEIGHT, 0),
			$click,
			0,
			PredictedResult::SUCCESS,
			0
		)));
	}

	public function tick() : void
	{
		if ($this->spawned && $this->playing) {
			$this->client->sendPacket($this->movement->build());
			foreach ($this->blockAcks as $sequence) {
				$this->session->send((new PacketWriter(JavaProtocol::PLAY_C_BLOCK_CHANGED_ACK))->varInt($sequence));
			}
			$this->blockAcks = [];
		}
		$this->client->flush();
	}

	public function onBedrockDisconnect(string $reason) : void
	{
		$this->session->disconnect($reason);
	}

	public function close(string $reason) : void
	{
		$this->client->close($reason);
	}

	public static function toJavaGameMode(GameMode $mode) : int
	{
		return match ($mode) {
			GameMode::CREATIVE => 1,
			GameMode::ADVENTURE => 2,
			GameMode::SPECTATOR, GameMode::SURVIVAL_VIEWER, GameMode::CREATIVE_VIEWER => 3,
			default => 0,
		};
	}
}
