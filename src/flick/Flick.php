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

namespace flick;

use aquarelay\plugin\Plugin;
use aquarelay\utils\MainLogger;
use flick\auth\JavaAuthUtils;
use flick\mapping\BiomeMapper;
use flick\mapping\BlockMapper;
use flick\mapping\EntityMapper;
use flick\mapping\ItemMapper;
use flick\network\JavaNetworkInterface;
use flick\session\JavaRegistries;
use flick\translator\Translators;
use flick\session\JavaSession;
use pocketmine\network\mcpe\protocol\ProtocolInfo;
use function dirname;
use function in_array;
use function is_int;
use function is_string;
use function microtime;
use function preg_replace;
use function substr;

class Flick extends Plugin
{
	private ?JavaNetworkInterface $network = null;
	private JavaRegistries $registries;
	private BlockMapper $blocks;
	private ItemMapper $items;
	private EntityMapper $entities;
	private BiomeMapper $biomes;
	private Translators $translators;
	private \OpenSSLAsymmetricKey $privateKey;
	private string $publicKeyDer;
	private bool $onlineMode;
	private int $compressionThreshold;
	private int $bedrockProtocol;
	private string $namePrefix;
	private string $motd;
	private ?int $tickTask = null;

	public function onEnable() : void
	{
		$this->saveDefaultConfig();
		$config = $this->getConfig() ?? throw new \RuntimeException('Flick has no config');

		$this->onlineMode = (bool) $config->getNested('java.online-mode', true);
		$this->compressionThreshold = (int) $config->getNested('java.compression-threshold', 256);
		$motd = $config->getNested('java.motd', '');
		$this->motd = is_string($motd) && $motd !== '' ? $motd : $this->getServer()->getMotd();
		$prefix = $config->getNested('players.name-prefix', '');
		$this->namePrefix = is_string($prefix) ? $prefix : '';

		$protocol = $config->getNested('bedrock.protocol', 0);
		$this->bedrockProtocol = is_int($protocol) && $protocol !== 0 ? $protocol : ProtocolInfo::CURRENT_PROTOCOL;
		if (!in_array($this->bedrockProtocol, ProtocolInfo::ACCEPTED_PROTOCOL, true)) {
			throw new \RuntimeException("AquaRelay does not support Bedrock protocol $this->bedrockProtocol");
		}

		$resources = $this->getResourcePath();
		$this->registries = new JavaRegistries($resources);
		$this->blocks = BlockMapper::load($resources . '/mappings');
		$this->items = ItemMapper::load($resources . '/mappings');
		$this->entities = EntityMapper::load($resources . '/mappings');
		$this->biomes = BiomeMapper::load($resources . '/mappings');
		$this->translators = Translators::createDefault();
		[$this->privateKey, $this->publicKeyDer] = JavaAuthUtils::generateKeyPair();

		$address = (string) $config->getNested('java.address', '0.0.0.0');
		$port = (int) $config->getNested('java.port', 25565);
		$this->network = new JavaNetworkInterface($this, $this->getServer(), $address, $port);
		try {
			$this->network->start();
		} catch (\RuntimeException $e) {
			$this->network = null;
			throw new \RuntimeException("Failed to listen on $address:$port: {$e->getMessage()}", 0, $e);
		}
		$this->tickTask = $this->getScheduler()->scheduleRepeating($this->tick(...), 1);

		if ($this->getServer()->getConfig()->getGameSettings()->getXboxAuth()) {
			$this->getLogger()->notice('Flick: Xbox Live authentication is on in AquaRelay, it only applies to Bedrock players. Java players are checked with Mojang' . ($this->onlineMode ? '' : ', but online-mode is off in Flick'));
		}
		$this->getLogger()->info("Flick: Java Edition " . \flick\protocol\JavaProtocol::VERSION_NAME . " clients can join on $address:$port");
	}

	public function onDisable() : void
	{
		if ($this->tickTask !== null) {
			$this->getScheduler()->cancelTask($this->tickTask);
			$this->tickTask = null;
		}
		$this->network?->shutdown();
		$this->network = null;
	}

	private function tick() : void
	{
		if ($this->network === null) {
			return;
		}
		$now = microtime(true);
		foreach ($this->network->getSessions() as $session) {
			$session->tick($now);
		}
	}

	public function getLogger() : MainLogger
	{
		return $this->getServer()->getLogger();
	}

	public function getSourcePath() : string
	{
		return dirname(__DIR__);
	}

	public function getResourcePath() : string
	{
		return dirname(__DIR__, 2) . '/resources';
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

	public function getBedrockProtocol() : int
	{
		return $this->bedrockProtocol;
	}

	public function getMotd() : string
	{
		return $this->motd;
	}

	/**
	 * Bedrock servers only take letters, digits, underscores and spaces, at most 16 of them.
	 */
	public function getBedrockName(string $javaName) : string
	{
		return substr(preg_replace('/[^A-Za-z0-9_ ]/', '', $this->namePrefix . $javaName) ?? $javaName, 0, 16);
	}

	/**
	 * @return array<int, JavaSession>
	 */
	public function getSessions() : array
	{
		return $this->network?->getSessions() ?? [];
	}
}
