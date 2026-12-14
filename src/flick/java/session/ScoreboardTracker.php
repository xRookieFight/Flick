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

use flick\java\protocol\JavaProtocol;
use flick\java\protocol\PacketWriter;
use flick\java\protocol\TextComponent;
use pocketmine\network\mcpe\protocol\SetDisplayObjectivePacket;
use pocketmine\network\mcpe\protocol\types\ScorePacketEntry;
use pocketmine\network\mcpe\protocol\types\ScorePacketEntryAction;

/**
 * Bedrock objectives and score lines. Every line gets its own owner so lines with the same text stay apart, the text
 * goes in the display name.
 */
final class ScoreboardTracker
{
	private const MODE_CREATE = 0;
	private const MODE_REMOVE = 1;
	private const MODE_UPDATE = 2;
	private const RENDER_INTEGER = 0;
	private const NUMBER_FORMAT_FIXED = 2;

	private const SLOTS = [
		SetDisplayObjectivePacket::DISPLAY_SLOT_LIST => 0,
		SetDisplayObjectivePacket::DISPLAY_SLOT_SIDEBAR => 1,
		SetDisplayObjectivePacket::DISPLAY_SLOT_BELOW_NAME => 2,
	];

	/** @var array<string, bool> objective name to whether it sorts ascending */
	private array $objectives = [];
	/** @var array<int, string> scoreboard id to objective */
	private array $lines = [];

	public function __construct(private readonly GameSession $session)
	{
	}

	public function display(string $slot, string $objective, string $displayName, int $sortOrder) : void
	{
		$javaSlot = self::SLOTS[$slot] ?? null;
		if ($javaSlot === null) {
			return;
		}
		$exists = isset($this->objectives[$objective]);
		$this->objectives[$objective] = $sortOrder === SetDisplayObjectivePacket::SORT_ORDER_ASCENDING;
		$this->session->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_SET_OBJECTIVE))
			->string($objective)
			->byte($exists ? self::MODE_UPDATE : self::MODE_CREATE)
			->nbt(TextComponent::fromLegacy($displayName))
			->varInt(self::RENDER_INTEGER)
			->bool(false));
		$this->session->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_SET_DISPLAY_OBJECTIVE))->varInt($javaSlot)->string($objective));
	}

	public function remove(string $objective) : void
	{
		if (!isset($this->objectives[$objective])) {
			return;
		}
		unset($this->objectives[$objective]);
		foreach ($this->lines as $id => $owner) {
			if ($owner === $objective) {
				unset($this->lines[$id]);
			}
		}
		$this->session->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_SET_OBJECTIVE))->string($objective)->byte(self::MODE_REMOVE));
	}

	public function update(ScorePacketEntry $entry) : void
	{
		if ($entry->action === ScorePacketEntryAction::REMOVE) {
			$objective = $this->lines[$entry->scoreboardId] ?? null;
			if ($objective !== null) {
				unset($this->lines[$entry->scoreboardId]);
				$this->session->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_RESET_SCORE))
					->string(self::owner($entry->scoreboardId))
					->bool(true)
					->string($objective));
			}

			return;
		}
		$objective = $entry->objectiveName;
		if ($objective === null || !isset($this->objectives[$objective])) {
			return;
		}
		$this->lines[$entry->scoreboardId] = $objective;
		$name = $entry->customName ?? (string) ($entry->actorUniqueId ?? $entry->scoreboardId);
		$ascending = $this->objectives[$objective];
		$writer = (new PacketWriter(JavaProtocol::PLAY_C_SET_SCORE))
			->string(self::owner($entry->scoreboardId))
			->string($objective)
			// Java always puts the highest score on top, so ascending objectives are flipped and show the real number
			->varInt($ascending ? -$entry->score : $entry->score)
			->bool(true)
			->nbt(TextComponent::fromLegacy($name));
		if ($ascending) {
			$writer->bool(true)->varInt(self::NUMBER_FORMAT_FIXED)->nbt(TextComponent::fromLegacy((string) $entry->score));
		} else {
			$writer->bool(false);
		}
		$this->session->sendPlay($writer);
	}

	private static function owner(int $scoreboardId) : string
	{
		return 'flick:' . $scoreboardId;
	}
}
