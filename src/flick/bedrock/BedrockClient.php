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

namespace flick\bedrock;

use aquarelay\event\default\player\PlayerPreLoginEvent;
use aquarelay\lang\TranslationFactory;
use aquarelay\network\encryption\EncryptionUtils;
use aquarelay\network\NetworkSession;
use aquarelay\network\NetworkSessionManager;
use aquarelay\network\PacketBatchDecoder;
use aquarelay\network\PacketHandlingException;
use aquarelay\network\PacketRelay;
use aquarelay\network\TransportType;
use aquarelay\ProxyServer;
use aquarelay\utils\LoginData;
use aquarelay\utils\Utils;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\DataDecodeException;
use pocketmine\network\mcpe\protocol\ClientToServerHandshakePacket;
use pocketmine\network\mcpe\protocol\DataPacket;
use pocketmine\network\mcpe\protocol\DisconnectPacket;
use pocketmine\network\mcpe\protocol\NetworkSettingsPacket;
use pocketmine\network\mcpe\protocol\PacketDecodeException;
use pocketmine\network\mcpe\protocol\PlayStatusPacket;
use pocketmine\network\mcpe\protocol\ProtocolInfo;
use pocketmine\network\mcpe\protocol\RequestNetworkSettingsPacket;
use pocketmine\network\mcpe\protocol\ResourcePackClientResponsePacket;
use pocketmine\network\mcpe\protocol\ResourcePacksInfoPacket;
use pocketmine\network\mcpe\protocol\ResourcePackStackPacket;
use pocketmine\network\mcpe\protocol\serializer\PacketBatch;
use pocketmine\network\mcpe\protocol\ServerboundPacket;
use pocketmine\network\mcpe\protocol\ServerToClientHandshakePacket;
use pocketmine\network\mcpe\protocol\types\ResourcePackClientResponseStatus;
use Ramsey\Uuid\UuidInterface;
use function array_shift;
use function json_decode;

/**
 * Plays the Bedrock client towards an in process NetworkSession of the proxy. From the proxy's point of view this is
 * a normal player, so backends, transfers and plugins work as usual.
 */
final class BedrockClient
{
	private const STATE_NETWORK_SETTINGS = 0;
	private const STATE_LOGIN = 1;
	private const STATE_RESOURCE_PACKS = 2;
	private const STATE_PLAYING = 3;
	private const STATE_CLOSED = 4;

	private static int $nextSessionId = -1;

	private NetworkSession $session;
	private int $state = self::STATE_NETWORK_SETTINGS;
	private bool $compression = false;
	/** @var string[] batches the proxy sent while we were busy, handled in order */
	private array $incoming = [];
	private bool $processing = false;
	/** @var string[] */
	private array $outgoing = [];

	public function __construct(
		private readonly ProxyServer $server,
		private readonly BedrockPacketListener $listener,
		private readonly int $protocol,
		private readonly string $username,
		private readonly UuidInterface $uuid,
		private readonly string $ip,
		private readonly int $port,
		private readonly string $serverAddress,
		private readonly ?string $skin,
		private readonly bool $slimSkin
	) {}

	public function getProtocol() : int
	{
		return $this->protocol;
	}

	public function getSession() : NetworkSession
	{
		return $this->session;
	}

	public function isConnected() : bool
	{
		return $this->state !== self::STATE_CLOSED;
	}

	public function connect() : void
	{
		$this->session = new NetworkSession(
			$this->server,
			NetworkSessionManager::getInstance(),
			new VirtualPacketSender($this),
			$this->ip,
			$this->port,
			self::$nextSessionId--,
			TransportType::fromProtocol($this->protocol)
		);
		$this->session->getLogger()->info('Java Edition session opened');
		$this->sendPacket(RequestNetworkSettingsPacket::create($this->protocol));
		$this->flush();
		// not done while the answer comes in, the proxy only switches to its login handler after sending it
		if ($this->state === self::STATE_LOGIN) {
			$this->login();
		}
	}

	/**
	 * Drops the player from the proxy, for example because the Java client left.
	 */
	public function close(string $reason) : void
	{
		if ($this->state === self::STATE_CLOSED) {
			return;
		}
		$this->state = self::STATE_CLOSED;
		$this->session->close($reason);
	}

	public function sendPacket(ServerboundPacket&DataPacket $packet) : void
	{
		$writer = new ByteBufferWriter();
		$packet->encode($writer, $this->protocol);
		$this->outgoing[] = $writer->getData();
	}

	/**
	 * Hands everything queued by sendPacket() to the proxy as one batch. While the proxy is still busy sending us
	 * something, this waits for the next tick: the proxy often changes its handler right after it sent a packet, and
	 * an answer arriving before that would land in the wrong one.
	 */
	public function flush() : void
	{
		if ($this->outgoing === [] || $this->state === self::STATE_CLOSED || $this->processing) {
			return;
		}
		$writer = new ByteBufferWriter();
		PacketBatch::encodeRaw($writer, $this->outgoing);
		$this->outgoing = [];
		// 0xff says "not compressed", there is no point in compressing for ourselves
		$this->session->handleEncodedPacket($this->compression ? "\xff" . $writer->getData() : $writer->getData());
	}

	/**
	 * Called by the VirtualPacketSender, possibly while we are still busy with an earlier batch.
	 */
	public function receiveBatch(string $payload) : void
	{
		$this->incoming[] = $payload;
		if ($this->processing) {
			return;
		}
		$this->processing = true;
		try {
			while (($batch = array_shift($this->incoming)) !== null) {
				$this->handleBatch($batch);
			}
		} finally {
			$this->processing = false;
		}
	}

	public function onTransportClosed() : void
	{
		if ($this->state === self::STATE_CLOSED) {
			return;
		}
		$this->state = self::STATE_CLOSED;
		$this->listener->onBedrockDisconnect('Disconnected');
	}

	private function handleBatch(string $payload) : void
	{
		if ($this->state === self::STATE_CLOSED) {
			return;
		}
		$compressed = $this->compression;
		try {
			foreach (PacketBatchDecoder::decodeRaw($payload, $compressed) as $buffer) {
				$packet = $this->decode($buffer);
				if ($packet !== null) {
					$this->handlePacket($packet);
				}
				if ($this->state === self::STATE_CLOSED) {
					return;
				}
			}
		} catch (PacketHandlingException $e) {
			$this->server->getLogger()->error("Flick: bad batch from the proxy: {$e->getMessage()}");
		}
	}

	private function decode(string $buffer) : ?DataPacket
	{
		try {
			return PacketRelay::decode($buffer, $this->protocol);
		} catch (PacketDecodeException | DataDecodeException $e) {
			$this->server->getLogger()->debug("Flick: skipped a packet the proxy sent: {$e->getMessage()}");

			return null;
		}
	}

	private function handlePacket(DataPacket $packet) : void
	{
		if ($packet instanceof DisconnectPacket) {
			$this->state = self::STATE_CLOSED;
			$this->listener->onBedrockDisconnect($packet->message ?? 'Disconnected');

			return;
		}
		if ($packet instanceof PlayStatusPacket && $packet->status !== PlayStatusPacket::LOGIN_SUCCESS && $packet->status !== PlayStatusPacket::PLAYER_SPAWN) {
			$this->state = self::STATE_CLOSED;
			$this->listener->onBedrockDisconnect(self::describeLoginFailure($packet->status));

			return;
		}

		switch ($this->state) {
			case self::STATE_NETWORK_SETTINGS:
				if ($packet instanceof NetworkSettingsPacket) {
					$this->compression = true;
					$this->state = self::STATE_LOGIN;
				}

				return;
			case self::STATE_LOGIN:
				// only shows up if the proxy runs its own encryption, which a virtual transport ignores anyway
				if ($packet instanceof ServerToClientHandshakePacket) {
					$this->sendPacket(ClientToServerHandshakePacket::create());
				}

				return;
			case self::STATE_RESOURCE_PACKS:
				if ($packet instanceof ResourcePacksInfoPacket) {
					$this->sendPacket(ResourcePackClientResponsePacket::create(ResourcePackClientResponseStatus::HAVE_ALL_PACKS, []));
				} elseif ($packet instanceof ResourcePackStackPacket) {
					$this->sendPacket(ResourcePackClientResponsePacket::create(ResourcePackClientResponseStatus::COMPLETED, []));
					$this->state = self::STATE_PLAYING;
				}

				return;
			case self::STATE_PLAYING:
				$this->listener->onBedrockPacket($packet);

				return;
		}
	}

	/**
	 * Does what UpstreamLoginHandler does after it verified a login, minus the Xbox Live check: Flick has checked the
	 * Java account already, and a Java player never has an Xbox Live login to show.
	 */
	private function login() : void
	{
		$gameVersion = Utils::protocolIdToVersion($this->protocol) ?? ProtocolInfo::MINECRAFT_VERSION_NETWORK;
		$clientData = ClientDataFactory::toJwt(ClientDataFactory::create($this->username, $this->uuid, $gameVersion, $this->serverAddress, $this->skin, $this->slimSkin));
		$unsigned = new LoginData($this->username, $this->uuid, '', [], $clientData, $this->protocol, serverAddress: $this->serverAddress);
		$loginPacket = EncryptionUtils::createSelfSignedLoginPacket($unsigned, $this->protocol, $this->ip);
		$loginData = new LoginData(
			username: $this->username,
			uuid: $this->uuid,
			xuid: '',
			chainData: json_decode($loginPacket->authInfoJson, true) ?? [],
			clientData: $loginPacket->clientDataJwt,
			protocolVersion: $this->protocol,
			publicKey: EncryptionUtils::getPublicKeyDerBase64(),
			authenticated: false,
			serverAddress: $this->serverAddress
		);

		$playerManager = $this->server->getPlayerManager();
		foreach ($playerManager->findByIdentity($this->username, $this->uuid) as $other) {
			$other->getNetworkSession()->disconnect(TranslationFactory::translate('session.login.other_location'), 'Logged in from another location');
		}
		if ($this->server->getOnlinePlayerCount() >= $this->server->getMaxPlayers()) {
			$this->session->rejectLogin(PlayStatusPacket::LOGIN_FAILED_SERVER_FULL, 'The proxy is full');

			return;
		}

		$event = new PlayerPreLoginEvent($this->session, $loginData, TranslationFactory::translate('player.disconnect.default'));
		$event->call();
		if ($event->isCancelled()) {
			$this->session->disconnect($event->getKickReason(), 'Cancelled by PlayerPreLoginEvent');

			return;
		}

		$this->session->setUsername($this->username);
		$this->session->getLogger()->setPrefix('NetworkSession: ' . $this->session->getDisplayName());
		$player = $playerManager->createPlayer($this->session, $loginData, $loginPacket);
		$this->session->setPlayer($player);
		$this->state = self::STATE_RESOURCE_PACKS;
		$this->session->onClientLoginSuccess();
	}

	private static function describeLoginFailure(int $status) : string
	{
		return match ($status) {
			PlayStatusPacket::LOGIN_FAILED_CLIENT => 'The server runs a newer version',
			PlayStatusPacket::LOGIN_FAILED_SERVER => 'The server runs an older version',
			PlayStatusPacket::LOGIN_FAILED_SERVER_FULL => 'The server is full',
			default => "Login failed (status $status)",
		};
	}
}
