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
use flick\edition\Edition;
use flick\java\JavaEdition;
use pocketmine\network\mcpe\protocol\ProtocolInfo;
use function dirname;
use function in_array;
use function is_array;
use function is_int;
use function is_string;
use function microtime;
use function preg_replace;
use function substr;

/**
 * The plugin itself only holds what every edition shares: the Bedrock protocol spoken to the proxy, player naming
 * and the tick loop. Each edition is turned on by its own config section.
 */
class Flick extends Plugin
{
	/** @var array<string, class-string<Edition>> config section to edition */
	private const EDITIONS = [
		'java' => JavaEdition::class,
	];

	/** @var Edition[] */
	private array $editions = [];
	private int $bedrockProtocol;
	private string $namePrefix;
	private ?int $tickTask = null;

	public function onEnable() : void
	{
		$this->saveDefaultConfig();
		$config = $this->getConfig() ?? throw new \RuntimeException('Flick has no config');

		$prefix = $config->getNested('players.name-prefix', '_');
		$this->namePrefix = is_string($prefix) ? $prefix : '';

		$protocol = $config->getNested('bedrock.protocol', 0);
		$this->bedrockProtocol = is_int($protocol) && $protocol !== 0 ? $protocol : ProtocolInfo::CURRENT_PROTOCOL;
		if (!in_array($this->bedrockProtocol, ProtocolInfo::ACCEPTED_PROTOCOL, true)) {
			throw new \RuntimeException("AquaRelay does not support Bedrock protocol $this->bedrockProtocol");
		}

		foreach (self::EDITIONS as $section => $class) {
			$settings = $config->get($section, []);
			if (!is_array($settings) || !($settings['enabled'] ?? true)) {
				continue;
			}
			$edition = new $class($this, $settings);
			$edition->start();
			$this->editions[] = $edition;
		}
		if ($this->editions === []) {
			$this->getLogger()->warning('Flick: every edition is disabled in the config, nobody can join through Flick');
		}
		$this->tickTask = $this->getScheduler()->scheduleRepeating($this->tick(...), 1);
	}

	public function onDisable() : void
	{
		if ($this->tickTask !== null) {
			$this->getScheduler()->cancelTask($this->tickTask);
			$this->tickTask = null;
		}
		foreach ($this->editions as $edition) {
			$edition->shutdown();
		}
		$this->editions = [];
	}

	private function tick() : void
	{
		$now = microtime(true);
		foreach ($this->editions as $edition) {
			$edition->tick($now);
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

	/**
	 * @return Edition[]
	 */
	public function getEditions() : array
	{
		return $this->editions;
	}

	public function getBedrockProtocol() : int
	{
		return $this->bedrockProtocol;
	}

	/**
	 * Bedrock servers only take letters, digits, underscores and spaces, at most 16 of them.
	 */
	public function getBedrockName(string $name) : string
	{
		return substr(preg_replace('/[^A-Za-z0-9_ ]/', '', $this->namePrefix . $name) ?? $name, 0, 16);
	}
}
