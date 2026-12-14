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
use pocketmine\network\mcpe\protocol\DataPacket;
use pocketmine\network\mcpe\protocol\LevelChunkPacket;
use pocketmine\network\mcpe\protocol\NetworkChunkPublisherUpdatePacket;
use pocketmine\network\mcpe\protocol\PlayStatusPacket;
use pocketmine\network\mcpe\protocol\RequestChunkRadiusPacket;
use pocketmine\network\mcpe\protocol\SetLocalPlayerAsInitializedPacket;
use pocketmine\network\mcpe\protocol\StartGamePacket;
use pocketmine\network\mcpe\protocol\types\GameMode;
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

	private BedrockClient $client;
	private ?StartGamePacket $startGame = null;
	private bool $playing = false;
	private bool $spawned = false;
	private int $javaEntityId = 1;
	private int $teleportId = 0;
	private Vector3 $position;
	private float $yaw = 0.0;
	private float $pitch = 0.0;
	private int $dimension = 0;
	private ChunkTranslator $chunks;
	/** @var string[] play packets that arrived while the client was still configuring */
	private array $pending = [];
	private ?int $chunkCenterX = null;
	private ?int $chunkCenterZ = null;

	public function __construct(private readonly JavaSession $session)
	{
		$this->position = Vector3::zero();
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
		$this->position = $packet->playerPosition->subtract(0, self::EYE_HEIGHT, 0);
		$this->yaw = $packet->yaw;
		$this->pitch = $packet->pitch;
		$this->dimension = $packet->levelSettings->spawnSettings->getDimension();
		$plugin = $this->session->getPlugin();
		$this->chunks = new ChunkTranslator($plugin->getBlockMapper(), $plugin->getBiomeMapper(), $plugin->getRegistries(), $packet->blockNetworkIdsAreHashes);
		$this->setChunkCenter((int) floor($this->position->x) >> 4, (int) floor($this->position->z) >> 4);

		$this->requestChunkRadius();
		$this->session->finishConfiguration();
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
		$gameMode = self::toJavaGameMode($startGame->playerGamemode);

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
			->byte($gameMode)
			->byte(-1)
			->bool(false)
			->bool(false)
			->bool(false)
			->varInt(0)
			->varInt(63)
			->bool(false)
			->bool(false));

		$this->sendAbilities($gameMode);
		$this->session->send((new PacketWriter(JavaProtocol::PLAY_C_GAME_EVENT))->byte(13)->float(0));
		foreach ($this->pending as $data) {
			$this->session->sendRaw($data);
		}
		$this->pending = [];
		$this->teleport();
	}

	private function sendAbilities(int $gameMode) : void
	{
		$flags = match ($gameMode) {
			1 => 0x01 | 0x04 | 0x08,
			3 => 0x01 | 0x02 | 0x04,
			default => 0,
		};
		$this->session->send((new PacketWriter(JavaProtocol::PLAY_C_PLAYER_ABILITIES))->byte($flags)->float(0.05)->float(0.1));
	}

	/**
	 * Puts the client where we think it is, it answers with ACCEPT_TELEPORTATION.
	 */
	public function teleport() : void
	{
		$this->session->send((new PacketWriter(JavaProtocol::PLAY_C_PLAYER_POSITION))
			->varInt(++$this->teleportId)
			->double($this->position->x)
			->double($this->position->y)
			->double($this->position->z)
			->double(0)->double(0)->double(0)
			->float($this->yaw)
			->float($this->pitch)
			->int(0));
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
	}

	public function tick() : void
	{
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
