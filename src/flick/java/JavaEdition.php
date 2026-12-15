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

namespace flick\java;

use aquarelay\ProxyServer;
use aquarelay\utils\MainLogger;
use flick\edition\Edition;
use flick\Flick;
use flick\java\auth\JavaAuthUtils;
use flick\java\mapping\BiomeMapper;
use flick\java\mapping\BlockMapper;
use flick\java\mapping\EffectMapper;
use flick\java\mapping\EntityMapper;
use flick\java\mapping\ItemMapper;
use flick\java\mapping\SoundMapper;
use flick\java\network\JavaNetworkInterface;
use flick\java\protocol\JavaProtocol;
use flick\java\session\JavaRegistries;
use flick\java\session\JavaSession;
use flick\java\skin\SkinStore;
use flick\java\translator\Translators;
use function base64_encode;
use function count;
use function file_get_contents;
use function getimagesizefromstring;
use function is_file;
use function is_string;
use function rtrim;
use function str_starts_with;
use const IMAGETYPE_PNG;

/**
 * Java Edition clients over TCP, configured by the java section of the config.
 */
final class JavaEdition implements Edition
{
	private const ICON_SIZE = 64;

	private ?JavaNetworkInterface $network = null;
	private JavaRegistries $registries;
	private BlockMapper $blocks;
	private ItemMapper $items;
	private EntityMapper $entities;
	private SoundMapper $sounds;
	private EffectMapper $effects;
	private BiomeMapper $biomes;
	private Translators $translators;
	private \OpenSSLAsymmetricKey $privateKey;
	private string $publicKeyDer;
	private bool $onlineMode;
	private ?SkinStore $skins;
	private int $compressionThreshold;
	private string $motd;
	private int $maxPlayers;
	private ?string $favicon;
	private string $brand;
	private string $address;
	private int $port;

	/**
	 * @param array<string, mixed> $config
	 */
	public function __construct(private readonly Flick $flick, array $config)
	{
		$this->onlineMode = (bool) ($config['online-mode'] ?? true);
		$this->skins = ($config['bedrock-skins'] ?? false) === true ? new SkinStore($this) : null;
		$this->compressionThreshold = (int) ($config['compression-threshold'] ?? 256);
		$motd = $config['motd'] ?? '';
		$this->motd = is_string($motd) && $motd !== '' ? $motd : $flick->getServer()->getMotd();
		$this->maxPlayers = (int) ($config['max-players'] ?? 0);
		$brand = $config['brand'] ?? '';
		$this->brand = is_string($brand) && $brand !== '' ? $brand : 'Flick';
		$icon = $config['icon'] ?? 'server-icon.png';
		$this->favicon = is_string($icon) && $icon !== '' ? $this->loadFavicon($icon) : null;
		$this->address = (string) ($config['address'] ?? '0.0.0.0');
		$this->port = (int) ($config['port'] ?? 25565);

		$resources = $flick->getResourcePath() . '/java';
		$this->registries = new JavaRegistries($resources);
		$this->blocks = BlockMapper::load($resources . '/mappings');
		$this->items = ItemMapper::load($resources . '/mappings');
		$this->entities = EntityMapper::load($resources . '/mappings');
		$this->biomes = BiomeMapper::load($resources . '/mappings');
		$this->sounds = SoundMapper::load($resources . '/mappings');
		$this->effects = EffectMapper::load($resources . '/mappings');
		$this->translators = Translators::createDefault();
		[$this->privateKey, $this->publicKeyDer] = JavaAuthUtils::generateKeyPair();
	}

	public function getName() : string
	{
		return 'Java Edition ' . JavaProtocol::VERSION_NAME;
	}

	public function start() : void
	{
		$this->network = new JavaNetworkInterface($this, $this->getServer(), $this->address, $this->port);
		try {
			$this->network->start();
		} catch (\RuntimeException $e) {
			$this->network = null;
			throw new \RuntimeException("Failed to listen on $this->address:$this->port: {$e->getMessage()}", 0, $e);
		}

		if ($this->getServer()->getConfig()->getGameSettings()->getXboxAuth()) {
			$this->getLogger()->notice('Flick: Xbox Live authentication is on in AquaRelay, it only applies to Bedrock players. Java players are checked with Mojang' . ($this->onlineMode ? '' : ', but online-mode is off in Flick'));
		}
		$this->getLogger()->info("Flick: {$this->getName()} clients can join on $this->address:$this->port");
	}

	public function shutdown() : void
	{
		$this->network?->shutdown();
		$this->network = null;
	}

	public function tick(float $now) : void
	{
		foreach ($this->getSessions() as $session) {
			$session->tick($now);
		}
	}

	public function getPlayerCount() : int
	{
		return count($this->getSessions());
	}

	/**
	 * @return array<int, JavaSession>
	 */
	public function getSessions() : array
	{
		return $this->network?->getSessions() ?? [];
	}

	/**
	 * Mojang profile properties, the skin among them, of the Java player who shows up on Bedrock under this name.
	 *
	 * @return list<array{name: string, value: string, signature: ?string}>
	 */
	public function getProfileProperties(string $bedrockName) : array
	{
		foreach ($this->getSessions() as $session) {
			if ($session->getProperties() !== [] && $this->flick->getBedrockName($session->getUsername()) === $bedrockName) {
				return $session->getProperties();
			}
		}
		return [];
	}

	/**
	 * Null unless bedrock-skins is on in the config.
	 */
	public function getSkins() : ?SkinStore
	{
		return $this->skins;
	}

	public function getFlick() : Flick
	{
		return $this->flick;
	}

	public function getServer() : ProxyServer
	{
		return $this->flick->getServer();
	}

	public function getLogger() : MainLogger
	{
		return $this->flick->getLogger();
	}

	public function getRegistries() : JavaRegistries
	{
		return $this->registries;
	}

	public function getBlockMapper() : BlockMapper
	{
		return $this->blocks;
	}

	public function getItemMapper() : ItemMapper
	{
		return $this->items;
	}

	public function getEntityMapper() : EntityMapper
	{
		return $this->entities;
	}

	public function getBiomeMapper() : BiomeMapper
	{
		return $this->biomes;
	}

	public function getSoundMapper() : SoundMapper
	{
		return $this->sounds;
	}

	public function getEffectMapper() : EffectMapper
	{
		return $this->effects;
	}

	public function getTranslators() : Translators
	{
		return $this->translators;
	}

	public function getPrivateKey() : \OpenSSLAsymmetricKey
	{
		return $this->privateKey;
	}

	public function getPublicKeyDer() : string
	{
		return $this->publicKeyDer;
	}

	public function isOnlineMode() : bool
	{
		return $this->onlineMode;
	}

	public function getCompressionThreshold() : int
	{
		return $this->compressionThreshold;
	}

	public function getMotd() : string
	{
		return $this->motd;
	}

	/**
	 * The Java server list limit, the proxy's when the config leaves it at 0.
	 */
	public function getMaxPlayers() : int
	{
		return $this->maxPlayers > 0 ? $this->maxPlayers : $this->flick->getServer()->getMaxPlayers();
	}

	/**
	 * The server list icon as a data URI, null without one.
	 */
	public function getFavicon() : ?string
	{
		return $this->favicon;
	}

	/**
	 * Shown as the server name in the Java debug screen.
	 */
	public function getBrand() : string
	{
		return $this->brand;
	}

	private function loadFavicon(string $path) : ?string
	{
		if (!str_starts_with($path, '/')) {
			$path = rtrim($this->flick->getDataFolder(), '/') . '/' . $path;
		}
		if (!is_file($path)) {
			return null;
		}
		$png = file_get_contents($path);
		$size = $png === false ? false : getimagesizefromstring($png);
		if ($size === false || $size[2] !== IMAGETYPE_PNG || $size[0] !== self::ICON_SIZE || $size[1] !== self::ICON_SIZE) {
			$this->flick->getLogger()->warning("Flick: the server icon $path has to be a " . self::ICON_SIZE . 'x' . self::ICON_SIZE . ' PNG, it is not shown');
			return null;
		}
		return 'data:image/png;base64,' . base64_encode($png);
	}
}
