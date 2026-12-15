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

namespace flick\java\session;

use flick\bedrock\BedrockClient;
use flick\bedrock\BedrockPacketListener;
use flick\bedrock\MovementState;
use flick\java\JavaEdition;
use flick\java\protocol\JavaProtocol;
use flick\java\protocol\PacketReader;
use flick\java\protocol\PacketWriter;
use flick\java\translator\clientbound\PlayerListTranslator;
use flick\java\world\ChunkTranslator;
use pocketmine\math\Vector3;
use pocketmine\nbt\tag\StringTag;
use pocketmine\nbt\tag\Tag;
use pocketmine\network\mcpe\protocol\DataPacket;
use pocketmine\network\mcpe\protocol\InventoryTransactionPacket;
use pocketmine\network\mcpe\protocol\PlayerActionPacket;
use pocketmine\network\mcpe\protocol\RequestChunkRadiusPacket;
use pocketmine\network\mcpe\protocol\RespawnPacket;
use pocketmine\network\mcpe\protocol\SetLocalPlayerAsInitializedPacket;
use pocketmine\network\mcpe\protocol\StartGamePacket;
use pocketmine\network\mcpe\protocol\types\BlockPosition;
use pocketmine\network\mcpe\protocol\types\BoolGameRule;
use pocketmine\network\mcpe\protocol\types\GameMode;
use pocketmine\network\mcpe\protocol\types\inventory\HandSlot;
use pocketmine\network\mcpe\protocol\types\inventory\PredictedResult;
use pocketmine\network\mcpe\protocol\types\inventory\TriggerType;
use pocketmine\network\mcpe\protocol\types\inventory\UseItemOnEntityTransactionData;
use pocketmine\network\mcpe\protocol\types\inventory\UseItemTransactionData;
use pocketmine\network\mcpe\protocol\types\PlayerAction;
use Ramsey\Uuid\UuidInterface;
use function floor;
use function max;
use function min;
use function random_int;
use const PHP_INT_MAX;
use const PHP_INT_MIN;

/**
 * State of one Java player and their Bedrock session once the Java login is done. The translators do the packet work.
 */
final class GameSession implements BedrockPacketListener
{
	/** Bedrock positions of players are at eye height, Java ones at the feet. */
	public const EYE_HEIGHT = MovementState::EYE_HEIGHT;
	private const MAX_CHUNK_RADIUS = 28;

	private const JAVA_ABILITY_INVULNERABLE = 0x01;
	private const JAVA_ABILITY_FLYING = 0x02;
	private const JAVA_ABILITY_MAY_FLY = 0x04;
	private const JAVA_ABILITY_INSTABUILD = 0x08;

	private const GAME_EVENT_CHANGE_GAME_MODE = 3;
	private const GAME_EVENT_LEVEL_CHUNKS_LOAD_START = 13;
	private const RESPAWN_KEEP_ATTRIBUTES_AND_DATA = 0x03;
	private const DIMENSION_ACK_TIMEOUT = 40;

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
	private EntityTracker $entities;
	private BossBarTracker $bossBars;
	private ScoreboardTracker $scoreboard;
	private FormTracker $forms;
	/** @var array<string, array{UuidInterface, string, string}> tab list players by uuid, with name and xuid */
	private array $listed = [];
	private PlayerInventory $inventory;
	/** @var string[] play packets that arrived while the client was still configuring */
	private array $pending = [];
	/** @var int[] block change sequences to acknowledge once the matching input went out */
	private array $blockAcks = [];
	private ?int $chunkCenterX = null;
	private ?int $chunkCenterZ = null;
	private bool $invulnerable = false;
	private bool $mayFly = false;
	private bool $instabuild = false;
	private float $flySpeed = 0.05;
	private float $walkSpeed = 0.1;
	private int $time = 0;
	private bool $daylightCycle = true;
	private float $health = 20.0;
	private int $food = 20;
	private float $saturation = 5.0;
	private float $experienceProgress = 0.0;
	private int $experienceLevel = 0;
	private bool $dead = false;
	private bool $awaitingDimensionAck = false;
	private int $dimensionAckTicks = 0;
	private bool $deathPending = false;
	private ?Tag $deathMessage = null;

	public function __construct(private readonly JavaSession $session)
	{
		$this->movement = new MovementState(Vector3::zero());
		$this->entities = new EntityTracker($this);
		$this->bossBars = new BossBarTracker($this);
		$this->scoreboard = new ScoreboardTracker($this);
		$this->forms = new FormTracker($this);
		$this->inventory = new PlayerInventory($this);
	}

	public function getInventory() : PlayerInventory
	{
		return $this->inventory;
	}

	public function getEntities() : EntityTracker
	{
		return $this->entities;
	}

	public function getBossBars() : BossBarTracker
	{
		return $this->bossBars;
	}

	public function getScoreboard() : ScoreboardTracker
	{
		return $this->scoreboard;
	}

	public function getForms() : FormTracker
	{
		return $this->forms;
	}

	public function getSession() : JavaSession
	{
		return $this->session;
	}

	public function getEdition() : JavaEdition
	{
		return $this->session->getEdition();
	}

	public function getClient() : BedrockClient
	{
		return $this->client;
	}

	public function getBedrockName() : string
	{
		return $this->getEdition()->getFlick()->getBedrockName($this->session->getUsername());
	}

	public function getStartGame() : ?StartGamePacket
	{
		return $this->startGame;
	}

	public function getMovement() : MovementState
	{
		return $this->movement;
	}

	public function getChunks() : ChunkTranslator
	{
		return $this->chunks;
	}

	public function getDimension() : int
	{
		return $this->dimension;
	}

	public function getJavaEntityId() : int
	{
		return $this->javaEntityId;
	}

	public function getGameMode() : int
	{
		return $this->gameMode;
	}

	public function getHotbarSlot() : int
	{
		return $this->hotbarSlot;
	}

	public function setHotbarSlot(int $slot) : void
	{
		$this->hotbarSlot = $slot;
	}

	public function isSpawned() : bool
	{
		return $this->spawned;
	}

	public function isAwaitingTeleport() : bool
	{
		return $this->awaitingTeleport;
	}

	public function connect() : void
	{
		$flick = $this->getEdition()->getFlick();
		$this->client = new BedrockClient(
			$flick->getServer(),
			$this,
			$flick->getBedrockProtocol(),
			$this->getBedrockName(),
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
		if ($this->startGame === null && !$packet instanceof StartGamePacket) {
			return;
		}
		try {
			$this->getEdition()->getTranslators()->getBedrock($packet)?->translate($this, $packet);
		} catch (\Throwable $e) {
			// one odd packet should not take the proxy down, the Java client just misses it
			$logger = $this->getEdition()->getLogger();
			$logger->error('Flick: could not translate ' . $packet->getName() . " for {$this->session->getUsername()}");
			$logger->logException($e);
		}
	}

	public function handleJavaPacket(int $id, PacketReader $in) : void
	{
		if ($this->playing && $this->spawned) {
			$this->getEdition()->getTranslators()->getJava($id)?->translate($this, $in);
		}
	}

	public function onStartGame(StartGamePacket $packet) : void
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
		$this->applyGameModeAbilities();
		$this->time = $packet->levelSettings->time;
		$daylightCycle = $packet->levelSettings->gameRules['dodaylightcycle'] ?? null;
		if ($daylightCycle instanceof BoolGameRule) {
			$this->daylightCycle = $daylightCycle->getValue();
		}
		$edition = $this->getEdition();
		$this->chunks = new ChunkTranslator($edition->getBlockMapper(), $edition->getBiomeMapper(), $edition->getRegistries(), $packet->blockNetworkIdsAreHashes);
		$this->updateChunkCenter();

		$this->requestChunkRadius();
		$this->session->finishConfiguration();
	}

	public function onSpawn() : void
	{
		if ($this->spawned) {
			return;
		}
		$this->spawned = true;
		$this->client->sendPacket(SetLocalPlayerAsInitializedPacket::create($this->startGame?->actorRuntimeId ?? 0));
		if ($this->playing) {
			$this->teleport();
		}
	}

	public function onPlayStarted() : void
	{
		$startGame = $this->startGame;
		if ($startGame === null || $this->playing) {
			return;
		}
		$this->playing = true;
		$login = (new PacketWriter(JavaProtocol::PLAY_C_LOGIN))
			->int($this->javaEntityId)
			->bool($startGame->levelSettings->hardcore)
			->stringArray(JavaRegistries::DIMENSIONS)
			->varInt($this->getEdition()->getServer()->getMaxPlayers())
			->varInt($this->session->getViewDistance())
			->varInt($startGame->levelSettings->serverChunkTickRadius)
			->bool(false)
			->bool(true)
			->bool(false);
		$this->session->send($this->writeSpawnInfo($login)
			->bool(false)
			->bool(false));

		$this->sendAbilities();
		$this->sendTime();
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

	private function writeSpawnInfo(PacketWriter $writer) : PacketWriter
	{
		$dimensionKey = JavaRegistries::DIMENSIONS[$this->dimension] ?? JavaRegistries::DIMENSIONS[0];

		return $writer
			->varInt($this->getEdition()->getRegistries()->getDimensionTypeId($dimensionKey))
			->string($dimensionKey)
			->long(0)
			->byte($this->gameMode)
			->byte(-1)
			->bool(false)
			->bool(false)
			->bool(false)
			->varInt(0)
			->varInt(63);
	}

	/**
	 * Play packets can't go out during configuration, those wait for onPlayStarted.
	 */
	public function sendPlay(PacketWriter|string $packet) : void
	{
		$data = $packet instanceof PacketWriter ? $packet->getData() : $packet;
		if ($this->playing) {
			$this->session->sendRaw($data);
		} else {
			$this->pending[] = $data;
		}
	}

	public function toJavaBlockState(int $bedrockId) : int
	{
		$blocks = $this->getEdition()->getBlockMapper();

		return $this->startGame?->blockNetworkIdsAreHashes ? $blocks->toJavaByHash($bedrockId) : $blocks->toJavaByRuntimeId($bedrockId);
	}

	public function toBedrockRuntimeId(int $bedrockId) : ?int
	{
		return $this->startGame?->blockNetworkIdsAreHashes ? $this->getEdition()->getBlockMapper()->runtimeIdOfHash($bedrockId) : $bedrockId;
	}

	public function playSound(string $bedrockSound, Vector3 $position, float $volume, float $pitch) : void
	{
		$sound = $this->getEdition()->getSoundMapper()->toJava($bedrockSound);
		if ($sound === null) {
			return;
		}
		// inline sound event, so the id does not have to match the client's registry
		$this->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_SOUND))
			->varInt(0)
			->string($sound[0])
			->bool(false)
			->varInt($sound[1])
			->int((int) floor($position->x * 8))
			->int((int) floor($position->y * 8))
			->int((int) floor($position->z * 8))
			->float($volume)
			->float($pitch)
			->long(random_int(PHP_INT_MIN, PHP_INT_MAX)));
	}

	/**
	 * @param array{int, float, float, float, float, int, list<array{string, int|float}>} $particle
	 */
	public function spawnParticle(array $particle, Vector3 $position, int $data = 0, ?int $count = null) : void
	{
		[$id, $offsetX, $offsetY, $offsetZ, $speed, $defaultCount, $arguments] = $particle;
		$writer = (new PacketWriter(JavaProtocol::PLAY_C_LEVEL_PARTICLES))
			->bool(false)
			->bool(false)
			->double($position->x)
			->double($position->y)
			->double($position->z)
			->float($offsetX)
			->float($offsetY)
			->float($offsetZ)
			->float($speed)
			->int($count ?? $defaultCount)
			->varInt($id);
		foreach ($arguments as [$type, $value]) {
			match ($type) {
				'var_int' => $writer->varInt((int) $value),
				'int' => $writer->int((int) $value),
				'float' => $writer->float((float) $value),
				'double' => $writer->double((float) $value),
				'block_data' => $writer->varInt($this->toJavaBlockState($data)),
				'color_data' => $writer->int((0xff << 24) | ($data & 0xffffff)),
				default => null,
			};
		}
		$this->sendPlay($writer);
	}

	public function levelEvent(int $event, Vector3 $position, int $data) : void
	{
		$this->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_LEVEL_EVENT))
			->int($event)
			->position((int) floor($position->x), (int) floor($position->y), (int) floor($position->z))
			->int($data)
			->bool(false));
	}

	public function listPlayer(UuidInterface $uuid, string $username, string $xuid) : void
	{
		$this->listed[$uuid->toString()] = [$uuid, $username, $xuid];
	}

	public function unlistPlayer(UuidInterface $uuid) : void
	{
		unset($this->listed[$uuid->toString()]);
	}

	/**
	 * @param list<array{name: string, value: string, signature: ?string}> $properties
	 */
	public function onSkinLoaded(string $xuid, array $properties) : void
	{
		$playerType = $this->getEdition()->getEntityMapper()->toJava('minecraft:player');
		foreach ($this->listed as [$uuid, $username, $listedXuid]) {
			if ($listedXuid !== $xuid) {
				continue;
			}
			$this->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_PLAYER_INFO_REMOVE))->varInt(1)->uuid($uuid));
			$this->sendPlay(PlayerListTranslator::addPlayers([[$uuid, $username, $properties]]));
			if ($playerType !== null) {
				$this->entities->respawnPlayer($uuid, $playerType);
			}
		}
	}

	public function isOwnRuntimeId(int $actorRuntimeId) : bool
	{
		return $actorRuntimeId === $this->startGame?->actorRuntimeId;
	}

	public function isOwnUniqueId(int $actorUniqueId) : bool
	{
		return $actorUniqueId === $this->startGame?->actorUniqueId;
	}

	public function setGameMode(int $gameMode) : void
	{
		$this->gameMode = $gameMode;
		$this->applyGameModeAbilities();
		if ($this->playing) {
			$this->session->send((new PacketWriter(JavaProtocol::PLAY_C_GAME_EVENT))->byte(self::GAME_EVENT_CHANGE_GAME_MODE)->float($gameMode));
			$this->sendAbilities();
		}
	}

	/**
	 * Vanilla defaults until the server sends its own abilities.
	 */
	private function applyGameModeAbilities() : void
	{
		$this->invulnerable = $this->gameMode === 1 || $this->gameMode === 3;
		$this->mayFly = $this->invulnerable;
		$this->instabuild = $this->gameMode === 1;
		$this->movement->flying = $this->gameMode === 3 || ($this->movement->flying && $this->mayFly);
	}

	/**
	 * Bedrock and Java use the same speed units, 0.05 flying and 0.1 walking by default.
	 */
	public function setAbilities(bool $invulnerable, bool $flying, bool $mayFly, bool $instabuild, float $flySpeed, float $walkSpeed) : void
	{
		$this->invulnerable = $invulnerable;
		$this->mayFly = $mayFly;
		$this->instabuild = $instabuild;
		$this->flySpeed = $flySpeed;
		$this->walkSpeed = $walkSpeed;
		// the client owns its flying state while it may fly, else a late update would drop it mid air
		$this->movement->flying = $mayFly ? ($this->movement->flying || $flying) : false;
		if ($this->playing) {
			$this->sendAbilities();
		}
	}

	private function sendAbilities() : void
	{
		$flags = ($this->invulnerable ? self::JAVA_ABILITY_INVULNERABLE : 0)
			| ($this->movement->flying ? self::JAVA_ABILITY_FLYING : 0)
			| ($this->mayFly ? self::JAVA_ABILITY_MAY_FLY : 0)
			| ($this->instabuild ? self::JAVA_ABILITY_INSTABUILD : 0);
		$this->session->send((new PacketWriter(JavaProtocol::PLAY_C_PLAYER_ABILITIES))->byte($flags)->float($this->flySpeed)->float($this->walkSpeed));
	}

	/**
	 * Server moved us, the Java client has to follow.
	 */
	public function moveTo(Vector3 $position, float $yaw, float $pitch) : void
	{
		$this->movement->teleport($position);
		$this->movement->yaw = $yaw;
		$this->movement->pitch = $pitch;
		if ($this->playing && $this->spawned) {
			$this->teleport();
		}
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

	public function confirmTeleport(int $teleportId) : void
	{
		if ($teleportId === $this->teleportId) {
			$this->awaitingTeleport = false;
		}
	}

	public function setChunkCenter(int $x, int $z) : void
	{
		if ($x === $this->chunkCenterX && $z === $this->chunkCenterZ) {
			return;
		}
		$this->chunkCenterX = $x;
		$this->chunkCenterZ = $z;
		$this->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_SET_CHUNK_CACHE_CENTER))->varInt($x)->varInt($z));
	}

	public function updateChunkCenter() : void
	{
		$this->setChunkCenter((int) floor($this->movement->position->x) >> 4, (int) floor($this->movement->position->z) >> 4);
	}

	public function acknowledgeBlockChange(int $sequence) : void
	{
		$this->blockAcks[] = $sequence;
	}

	public function useItem(int $action, BlockPosition $block, int $face, Vector3 $click) : void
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
			$this->inventory->getHotbarItem($this->hotbarSlot),
			$this->movement->position->add(0, self::EYE_HEIGHT, 0),
			$click,
			0,
			PredictedResult::SUCCESS,
			0
		)));
	}

	public function useItemOnEntity(int $actorRuntimeId, int $action) : void
	{
		$this->client->sendPacket($this->movement->build());
		$this->client->sendPacket(InventoryTransactionPacket::create(0, null, UseItemOnEntityTransactionData::new(
			[],
			$actorRuntimeId,
			$action,
			$this->hotbarSlot,
			HandSlot::MAINHAND,
			$this->inventory->getHotbarItem($this->hotbarSlot),
			$this->movement->position->add(0, self::EYE_HEIGHT, 0),
			Vector3::zero()
		)));
	}

	public function setTime(int $time) : void
	{
		$this->time = $time;
		$this->sendTime();
	}

	public function setDaylightCycle(bool $enabled) : void
	{
		$this->daylightCycle = $enabled;
		$this->sendTime();
	}

	/**
	 * Java runs the overworld clock itself at the given rate, Bedrock sends the time again whenever it jumps.
	 */
	private function sendTime() : void
	{
		$dayTime = $this->time % 24000;
		$this->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_SET_TIME))
			->long($this->time)
			->varInt(1)
			->varInt(0)
			->varLong($dayTime < 0 ? $dayTime + 24000 : $dayTime)
			->float(0)
			->float($this->daylightCycle ? 1 : 0));
	}

	/**
	 * Null keeps the current value, Bedrock only sends the attributes that changed.
	 */
	public function updateHealth(?float $health, ?int $food, ?float $saturation) : void
	{
		$this->health = $health ?? $this->health;
		$this->food = $food ?? $this->food;
		$this->saturation = $saturation ?? $this->saturation;
		$this->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_SET_HEALTH))->float($this->health)->varInt($this->food)->float($this->saturation));
		if ($this->health <= 0 && !$this->dead && $this->spawned) {
			$this->dead = true;
			$this->deathPending = true;
		} elseif ($this->health > 0 && $this->dead) {
			// revived without the respawn handshake, a plugin or a forced respawn
			$this->respawn();
		}
	}

	public function updateExperience(?float $progress, ?int $level) : void
	{
		$this->experienceProgress = $progress ?? $this->experienceProgress;
		$this->experienceLevel = $level ?? $this->experienceLevel;
		$this->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_SET_EXPERIENCE))->float($this->experienceProgress)->varInt($this->experienceLevel)->varInt(0));
	}

	/**
	 * The death screen goes up on the next tick, the message and the health update come in either order.
	 */
	public function onDeath(?Tag $message) : void
	{
		if (!$this->spawned) {
			return;
		}
		$this->dead = true;
		$this->deathPending = true;
		$this->deathMessage = $message ?? $this->deathMessage;
	}

	public function requestRespawn() : void
	{
		if ($this->dead) {
			$this->client->sendPacket(RespawnPacket::create(Vector3::zero(), RespawnPacket::CLIENT_READY_TO_SPAWN, $this->startGame?->actorRuntimeId ?? 0));
		}
	}

	/**
	 * Bedrock is ready to put us back, at the eye height position it sent.
	 */
	public function onReadyToSpawn(Vector3 $position) : void
	{
		if (!$this->dead) {
			return;
		}
		$runtimeId = $this->startGame?->actorRuntimeId ?? 0;
		$this->client->sendPacket(PlayerActionPacket::create($runtimeId, PlayerAction::RESPAWN, new BlockPosition(0, 0, 0), new BlockPosition(0, 0, 0), -1));
		$this->movement->teleport($position->subtract(0, self::EYE_HEIGHT, 0));
		$this->respawn();
	}

	private function respawn() : void
	{
		$this->dead = false;
		$this->deathMessage = null;
		if ($this->deathPending) {
			// the death screen never went up, nothing to undo on the Java side
			$this->deathPending = false;

			return;
		}

		$this->sendJavaRespawn();
		$this->session->send((new PacketWriter(JavaProtocol::PLAY_C_GAME_EVENT))->byte(self::GAME_EVENT_LEVEL_CHUNKS_LOAD_START)->float(0));
		$this->teleport();
	}

	/**
	 * The proxy switches backends with this as well, hopping through another dimension when both use the same one.
	 * Position is at the feet here.
	 */
	public function changeDimension(int $dimension, Vector3 $position) : void
	{
		$this->dimension = $dimension;
		$this->awaitingDimensionAck = true;
		$this->dimensionAckTicks = 0;
		$this->chunkCenterX = $this->chunkCenterZ = null;
		$this->movement->teleport($position);
		if ($this->playing) {
			$this->sendJavaRespawn();
			$this->teleport();
		}
	}

	/**
	 * Bedrock tells the client the new dimension is ready, the client acks it back.
	 */
	public function onDimensionChangeAck() : void
	{
		if (!$this->awaitingDimensionAck) {
			return;
		}
		$this->awaitingDimensionAck = false;
		$zero = new BlockPosition(0, 0, 0);
		$this->client->sendPacket(PlayerActionPacket::create($this->startGame?->actorRuntimeId ?? 0, PlayerAction::DIMENSION_CHANGE_ACK, $zero, $zero, 0));
		$this->session->send((new PacketWriter(JavaProtocol::PLAY_C_GAME_EVENT))->byte(self::GAME_EVENT_LEVEL_CHUNKS_LOAD_START)->float(0));
		$this->teleport();
	}

	/**
	 * Java builds a new player on respawn, so everything that lives on the player goes out again.
	 */
	private function sendJavaRespawn() : void
	{
		$this->session->send($this->writeSpawnInfo(new PacketWriter(JavaProtocol::PLAY_C_RESPAWN))->byte(self::RESPAWN_KEEP_ATTRIBUTES_AND_DATA));
		$this->sendAbilities();
		$this->session->send((new PacketWriter(JavaProtocol::PLAY_C_SET_HELD_SLOT))->varInt($this->hotbarSlot));
		$this->inventory->sendContent();
		$this->session->send((new PacketWriter(JavaProtocol::PLAY_C_SET_HEALTH))->float($this->health)->varInt($this->food)->float($this->saturation));
		$this->session->send((new PacketWriter(JavaProtocol::PLAY_C_SET_EXPERIENCE))->float($this->experienceProgress)->varInt($this->experienceLevel)->varInt(0));
		$this->sendTime();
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

	public function tick() : void
	{
		if ($this->spawned && $this->playing) {
			if (!$this->awaitingDimensionAck) {
				$this->client->sendPacket($this->movement->build());
			} elseif (++$this->dimensionAckTicks >= self::DIMENSION_ACK_TIMEOUT) {
				// not every server sends its side of the ack, don't sit in limbo forever
				$this->onDimensionChangeAck();
			}
			foreach ($this->blockAcks as $sequence) {
				$this->session->send((new PacketWriter(JavaProtocol::PLAY_C_BLOCK_CHANGED_ACK))->varInt($sequence));
			}
			$this->blockAcks = [];
			if ($this->deathPending) {
				$this->deathPending = false;
				$this->session->send((new PacketWriter(JavaProtocol::PLAY_C_PLAYER_COMBAT_KILL))
					->varInt($this->javaEntityId)
					->nbt($this->deathMessage ?? new StringTag('')));
			}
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
