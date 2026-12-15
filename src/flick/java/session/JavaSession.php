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

use flick\java\auth\JavaAuthUtils;
use flick\java\auth\MojangAuthThread;
use flick\java\JavaEdition;
use flick\java\network\JavaNetworkInterface;
use flick\java\protocol\JavaProtocol;
use flick\java\protocol\PacketDecodeException;
use flick\java\protocol\PacketReader;
use flick\java\protocol\PacketWriter;
use flick\java\protocol\TextComponent;
use pmmp\thread\Thread;
use pocketmine\snooze\SleeperHandlerEntry;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use function count;
use function is_array;
use function is_string;
use function json_decode;
use function json_encode;
use function microtime;
use function openssl_private_decrypt;
use function preg_match;
use function random_bytes;
use function strlen;
use const JSON_THROW_ON_ERROR;
use const OPENSSL_PKCS1_PADDING;

/**
 * One Java client, from the handshake until it leaves. Play state packets go to the GameSession.
 */
final class JavaSession
{
	public const STATE_HANDSHAKE = 0;
	public const STATE_STATUS = 1;
	public const STATE_LOGIN = 2;
	public const STATE_CONFIGURATION = 3;
	public const STATE_PLAY = 4;
	public const STATE_CLOSED = 5;

	private const KEEP_ALIVE_INTERVAL = 10.0;
	private const KEEP_ALIVE_TIMEOUT = 30.0;
	private const LOGIN_TIMEOUT = 30.0;

	private int $state = self::STATE_HANDSHAKE;
	private int $protocolVersion = 0;
	private string $serverAddress = '';
	private string $username = '';
	private ?UuidInterface $uuid = null;
	/** @var list<array{name: string, value: string, signature: ?string}> */
	private array $properties = [];
	private string $verifyToken = '';
	private ?MojangAuthThread $authThread = null;
	private ?SleeperHandlerEntry $authSleeperEntry = null;
	private float $connectTime;
	private float $lastKeepAliveSent = 0.0;
	private ?int $pendingKeepAlive = null;
	private int $viewDistance = 8;
	private ?GameSession $game = null;

	public function __construct(
		private readonly JavaEdition $edition,
		private readonly JavaNetworkInterface $network,
		private readonly int $connectionId,
		private readonly string $ip,
		private readonly int $port
	) {
		$this->connectTime = microtime(true);
	}

	public function getEdition() : JavaEdition
	{
		return $this->edition;
	}

	public function getState() : int
	{
		return $this->state;
	}

	public function getUsername() : string
	{
		return $this->username;
	}

	public function getUuid() : ?UuidInterface
	{
		return $this->uuid;
	}

	/**
	 * @return list<array{name: string, value: string, signature: ?string}>
	 */
	public function getProperties() : array
	{
		return $this->properties;
	}

	public function getGame() : ?GameSession
	{
		return $this->game;
	}

	public function getIp() : string
	{
		return $this->ip;
	}

	public function getPort() : int
	{
		return $this->port;
	}

	public function getServerAddress() : string
	{
		return $this->serverAddress;
	}

	public function getViewDistance() : int
	{
		return $this->viewDistance;
	}

	public function send(PacketWriter $packet) : void
	{
		if ($this->state !== self::STATE_CLOSED) {
			$this->network->sendPacket($this->connectionId, $packet->getData());
		}
	}

	public function sendRaw(string $packet) : void
	{
		if ($this->state !== self::STATE_CLOSED) {
			$this->network->sendPacket($this->connectionId, $packet);
		}
	}

	public function handlePacket(string $buffer) : void
	{
		if ($this->state === self::STATE_CLOSED) {
			return;
		}
		$reader = new PacketReader($buffer);
		try {
			$id = $reader->varInt();
			match ($this->state) {
				self::STATE_HANDSHAKE => $this->handleHandshake($id, $reader),
				self::STATE_STATUS => $this->handleStatus($id, $reader),
				self::STATE_LOGIN => $this->handleLogin($id, $reader),
				self::STATE_CONFIGURATION => $this->handleConfiguration($id, $reader),
				self::STATE_PLAY => $this->handlePlay($id, $reader),
				default => null,
			};
		} catch (PacketDecodeException $e) {
			$this->edition->getLogger()->debug("Flick: bad packet from $this->ip: {$e->getMessage()}");
			$this->disconnect('Bad packet');
		} catch (\Throwable $e) {
			$this->edition->getLogger()->logException($e);
			$this->disconnect('Internal error');
		}
	}

	private function handleHandshake(int $id, PacketReader $in) : void
	{
		if ($id !== JavaProtocol::HANDSHAKE_INTENTION) {
			$this->close('Expected a handshake');

			return;
		}
		$this->protocolVersion = $in->varInt();
		$this->serverAddress = $in->string(255);
		$in->unsignedShort();
		$intent = $in->varInt();
		$this->state = match ($intent) {
			JavaProtocol::INTENT_STATUS => self::STATE_STATUS,
			JavaProtocol::INTENT_LOGIN, JavaProtocol::INTENT_TRANSFER => self::STATE_LOGIN,
			default => throw new PacketDecodeException("Unknown intent $intent"),
		};
	}

	private function handleStatus(int $id, PacketReader $in) : void
	{
		if ($id === JavaProtocol::STATUS_S_REQUEST) {
			$server = $this->edition->getServer();
			$status = [
				'version' => ['name' => JavaProtocol::VERSION_NAME, 'protocol' => JavaProtocol::VERSION],
				'players' => ['max' => $this->edition->getMaxPlayers(), 'online' => $server->getOnlinePlayerCount()],
				'description' => ['text' => $this->edition->getMotd()],
			];
			$favicon = $this->edition->getFavicon();
			if ($favicon !== null) {
				$status['favicon'] = $favicon;
			}
			$this->send((new PacketWriter(JavaProtocol::STATUS_C_RESPONSE))->string(json_encode($status, JSON_THROW_ON_ERROR)));
		} elseif ($id === JavaProtocol::STATUS_S_PING) {
			$this->send((new PacketWriter(JavaProtocol::STATUS_C_PONG))->long($in->long()));
			$this->close('Status ping done');
		}
	}

	private function handleLogin(int $id, PacketReader $in) : void
	{
		switch ($id) {
			case JavaProtocol::LOGIN_S_HELLO:
				if ($this->username !== '') {
					throw new PacketDecodeException('Second login start');
				}
				if ($this->protocolVersion !== JavaProtocol::VERSION) {
					$this->disconnect('Flick supports Java Edition ' . JavaProtocol::VERSION_NAME . ' only');

					return;
				}
				$name = $in->string(16);
				$in->uuid();
				if (preg_match('/^[A-Za-z0-9_]{1,16}$/', $name) !== 1) {
					$this->disconnect('Invalid name');

					return;
				}
				$this->username = $name;
				if ($this->edition->isOnlineMode()) {
					$this->verifyToken = random_bytes(4);
					$this->send((new PacketWriter(JavaProtocol::LOGIN_C_HELLO))
						->string('')
						->byteArray($this->edition->getPublicKeyDer())
						->byteArray($this->verifyToken)
						->bool(true));
				} else {
					$this->uuid = JavaAuthUtils::offlineUuid($name);
					$this->finishLogin();
				}

				return;
			case JavaProtocol::LOGIN_S_KEY:
				if ($this->verifyToken === '' || $this->authThread !== null) {
					throw new PacketDecodeException('Unexpected encryption response');
				}
				$secret = $this->decryptRsa($in->byteArray(256));
				$token = $this->decryptRsa($in->byteArray(256));
				if ($secret === null || strlen($secret) !== 16 || $token !== $this->verifyToken) {
					$this->disconnect('Encryption failed');

					return;
				}
				$this->network->enableEncryption($this->connectionId, $secret);
				$this->startAuthentication(JavaAuthUtils::serverHash('', $secret, $this->edition->getPublicKeyDer()));

				return;
			case JavaProtocol::LOGIN_S_ACKNOWLEDGED:
				if ($this->uuid === null) {
					throw new PacketDecodeException('Login acknowledged too early');
				}
				$this->state = self::STATE_CONFIGURATION;
				$this->lastKeepAliveSent = microtime(true);
				$this->game = new GameSession($this);
				$this->game->connect();

				return;
		}
	}

	private function decryptRsa(string $data) : ?string
	{
		return openssl_private_decrypt($data, $result, $this->edition->getPrivateKey(), OPENSSL_PKCS1_PADDING) ? $result : null;
	}

	private function startAuthentication(string $serverHash) : void
	{
		$this->authSleeperEntry = $this->edition->getServer()->getTickSleeper()->addNotifier($this->onAuthenticated(...));
		$this->authThread = new MojangAuthThread($this->authSleeperEntry, $this->username, $serverHash);
		$this->authThread->start(Thread::INHERIT_NONE);
	}

	private function onAuthenticated() : void
	{
		$thread = $this->authThread;
		if ($thread === null || !$thread->isFinished()) {
			return;
		}
		$thread->join();
		$this->authThread = null;
		if ($this->authSleeperEntry !== null) {
			$this->edition->getServer()->getTickSleeper()->removeNotifier($this->authSleeperEntry->getNotifierId());
			$this->authSleeperEntry = null;
		}
		if ($this->state !== self::STATE_LOGIN) {
			return;
		}

		$response = $thread->getResponse();
		if ($response === null) {
			$error = $thread->getError();
			if ($error !== null) {
				$this->edition->getLogger()->warning("Flick: could not reach the Mojang session server: $error");
			}
			$this->disconnect($error !== null ? 'Authentication servers are down, try again later' : 'Failed to verify username');

			return;
		}

		$profile = json_decode($response, true);
		$id = is_array($profile) ? $profile['id'] ?? null : null;
		$name = is_array($profile) ? $profile['name'] ?? null : null;
		if (!is_string($id) || !is_string($name) || preg_match('/^[0-9a-f]{32}$/', $id) !== 1) {
			$this->disconnect('Failed to verify username');

			return;
		}
		$this->username = $name;
		$this->uuid = Uuid::fromString($id);
		foreach ($profile['properties'] ?? [] as $property) {
			if (is_array($property) && is_string($property['name'] ?? null) && is_string($property['value'] ?? null)) {
				$this->properties[] = [
					'name' => $property['name'],
					'value' => $property['value'],
					'signature' => is_string($property['signature'] ?? null) ? $property['signature'] : null,
				];
			}
		}
		$this->finishLogin();
	}

	private function finishLogin() : void
	{
		$threshold = $this->edition->getCompressionThreshold();
		if ($threshold >= 0) {
			$this->send((new PacketWriter(JavaProtocol::LOGIN_C_COMPRESSION))->varInt($threshold));
			$this->network->setCompression($this->connectionId, $threshold);
		}

		$packet = (new PacketWriter(JavaProtocol::LOGIN_C_FINISHED))
			->uuid($this->uuid ?? throw new \LogicException('No UUID'))
			->string($this->username)
			->varInt(count($this->properties));
		foreach ($this->properties as $property) {
			$packet->string($property['name'])->string($property['value'])->bool($property['signature'] !== null);
			if ($property['signature'] !== null) {
				$packet->string($property['signature']);
			}
		}
		$this->send($packet->uuid(Uuid::uuid4()));
		$this->edition->getLogger()->info("Flick: $this->username ($this->uuid) logged in from $this->ip");
	}

	private function handleConfiguration(int $id, PacketReader $in) : void
	{
		switch ($id) {
			case JavaProtocol::CONFIG_S_CLIENT_INFORMATION:
				$in->string(16);
				$this->viewDistance = $in->signedByte();
				$this->game?->onViewDistanceChanged();

				return;
			case JavaProtocol::CONFIG_S_KEEP_ALIVE:
				$this->onKeepAlive($in->long());

				return;
			case JavaProtocol::CONFIG_S_FINISH:
				$this->state = self::STATE_PLAY;
				$this->game?->onPlayStarted();

				return;
		}
	}

	private function handlePlay(int $id, PacketReader $in) : void
	{
		if ($id === JavaProtocol::PLAY_S_KEEP_ALIVE) {
			$this->onKeepAlive($in->long());

			return;
		}
		if ($id === JavaProtocol::PLAY_S_CLIENT_INFORMATION) {
			$in->string(16);
			$this->viewDistance = $in->signedByte();
			$this->game?->onViewDistanceChanged();

			return;
		}
		$this->game?->handleJavaPacket($id, $in);
	}

	/**
	 * Ends the configuration phase, the game session calls it once it knows the world.
	 */
	public function finishConfiguration() : void
	{
		$this->send((new PacketWriter(JavaProtocol::CONFIG_C_CUSTOM_PAYLOAD))->string('minecraft:brand')->string($this->edition->getBrand()));
		foreach ($this->edition->getRegistries()->getConfigurationPackets() as $packet) {
			$this->sendRaw($packet);
		}
		$this->send(new PacketWriter(JavaProtocol::CONFIG_C_FINISH));
	}

	private function onKeepAlive(int $id) : void
	{
		if ($id === $this->pendingKeepAlive) {
			$this->pendingKeepAlive = null;
		}
	}

	public function tick(float $now) : void
	{
		if ($this->state <= self::STATE_LOGIN && $now - $this->connectTime > self::LOGIN_TIMEOUT) {
			$this->disconnect('Took too long to log in');

			return;
		}
		if ($this->state === self::STATE_CONFIGURATION || $this->state === self::STATE_PLAY) {
			if ($this->pendingKeepAlive !== null && $now - $this->lastKeepAliveSent > self::KEEP_ALIVE_TIMEOUT) {
				$this->disconnect('Timed out');

				return;
			}
			if ($this->pendingKeepAlive === null && $now - $this->lastKeepAliveSent > self::KEEP_ALIVE_INTERVAL) {
				$this->pendingKeepAlive = (int) ($now * 1000);
				$this->lastKeepAliveSent = $now;
				$this->send((new PacketWriter($this->state === self::STATE_PLAY ? JavaProtocol::PLAY_C_KEEP_ALIVE : JavaProtocol::CONFIG_C_KEEP_ALIVE))->long($this->pendingKeepAlive));
			}
		}
		$this->game?->tick();
	}

	/**
	 * Tells the client why, in the way its current state understands, then closes.
	 */
	public function disconnect(string $reason) : void
	{
		if ($this->state === self::STATE_CLOSED) {
			return;
		}
		match ($this->state) {
			self::STATE_LOGIN => $this->send((new PacketWriter(JavaProtocol::LOGIN_C_DISCONNECT))->string(json_encode(['text' => $reason], JSON_THROW_ON_ERROR))),
			self::STATE_CONFIGURATION => $this->send((new PacketWriter(JavaProtocol::CONFIG_C_DISCONNECT))->nbt(TextComponent::fromLegacy($reason))),
			self::STATE_PLAY => $this->send((new PacketWriter(JavaProtocol::PLAY_C_DISCONNECT))->nbt(TextComponent::fromLegacy($reason))),
			default => null,
		};
		$this->close($reason);
	}

	/**
	 * Closes without telling the client.
	 */
	public function close(string $reason) : void
	{
		if ($this->state === self::STATE_CLOSED) {
			return;
		}
		$this->network->close($this->connectionId);
		$this->onClose($reason);
	}

	/**
	 * The connection is gone, whoever closed it.
	 */
	public function onClose(string $reason) : void
	{
		$wasPlaying = $this->username !== '' && $this->state >= self::STATE_CONFIGURATION;
		$this->state = self::STATE_CLOSED;
		$this->game?->close($reason);
		$this->game = null;
		if ($this->authSleeperEntry !== null) {
			$this->edition->getServer()->getTickSleeper()->removeNotifier($this->authSleeperEntry->getNotifierId());
			$this->authSleeperEntry = null;
		}
		if ($wasPlaying) {
			$this->edition->getLogger()->info("Flick: $this->username left ($reason)");
		}
	}
}
