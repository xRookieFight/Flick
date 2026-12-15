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

namespace flick\java\skin;

use flick\java\JavaEdition;
use pmmp\thread\Thread;
use function array_shift;
use function count;
use function ctype_digit;
use function is_array;
use function is_string;
use function json_decode;

/**
 * Signed skins of Bedrock players, fetched once per Xbox account for the whole proxy. Lookups queue up so a full
 * server joining at once does not start a thread per player.
 */
final class SkinStore
{
	private const MAX_RUNNING = 4;

	/** @var array<string, list<array{name: string, value: string, signature: ?string}>> by xuid, empty when there is none */
	private array $skins = [];
	/** @var array<string, true> */
	private array $requested = [];
	/** @var list<string> */
	private array $queue = [];
	/** @var array<int, GeyserSkinThread> by sleeper notifier id */
	private array $running = [];

	public function __construct(private readonly JavaEdition $edition)
	{
	}

	/**
	 * The skin properties when they are known, otherwise null and they get looked up.
	 *
	 * @return list<array{name: string, value: string, signature: ?string}>|null
	 */
	public function get(string $xuid) : ?array
	{
		if (isset($this->skins[$xuid])) {
			return $this->skins[$xuid];
		}
		if (!isset($this->requested[$xuid]) && ctype_digit($xuid)) {
			$this->requested[$xuid] = true;
			$this->queue[] = $xuid;
			$this->startNext();
		}
		return null;
	}

	private function startNext() : void
	{
		while (count($this->running) < self::MAX_RUNNING && ($xuid = array_shift($this->queue)) !== null) {
			$sleeper = $this->edition->getServer()->getTickSleeper();
			$entry = $sleeper->addNotifier(function () use (&$entry) : void {
				$this->onFinished($entry->getNotifierId());
			});
			$thread = new GeyserSkinThread($entry, $xuid);
			$this->running[$entry->getNotifierId()] = $thread;
			$thread->start(Thread::INHERIT_NONE);
		}
	}

	private function onFinished(int $notifierId) : void
	{
		$thread = $this->running[$notifierId] ?? null;
		if ($thread === null || !$thread->isFinished()) {
			return;
		}
		$thread->join();
		unset($this->running[$notifierId]);
		$this->edition->getServer()->getTickSleeper()->removeNotifier($notifierId);

		$xuid = $thread->getXuid();
		$response = $thread->getResponse();
		if ($response === null) {
			// a failed request may work for the next player list entry
			unset($this->requested[$xuid]);
		} else {
			$skin = json_decode($response, true);
			$this->skins[$xuid] = is_array($skin) && is_string($skin['value'] ?? null) && is_string($skin['signature'] ?? null)
				? [['name' => 'textures', 'value' => $skin['value'], 'signature' => $skin['signature']]]
				: [];
			if ($this->skins[$xuid] !== []) {
				foreach ($this->edition->getSessions() as $session) {
					$session->getGame()?->onSkinLoaded($xuid, $this->skins[$xuid]);
				}
			}
		}
		$this->startNext();
	}
}
