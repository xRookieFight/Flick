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

namespace flick\java\translator\clientbound;

use flick\java\session\GameSession;
use flick\java\translator\BedrockTranslator;
use pocketmine\network\mcpe\protocol\DataPacket;
use pocketmine\network\mcpe\protocol\UpdateAttributesPacket;

/**
 * @implements BedrockTranslator<UpdateAttributesPacket>
 */
final class UpdateAttributesTranslator implements BedrockTranslator
{
	public function translate(GameSession $session, DataPacket $packet) : void
	{
		if (!$session->isOwnRuntimeId($packet->actorRuntimeId)) {
			return;
		}
		$values = [];
		foreach ($packet->entries as $entry) {
			$values[$entry->getId()] = $entry->getCurrent();
		}
		$health = $values['minecraft:health'] ?? null;
		$food = $values['minecraft:player.hunger'] ?? null;
		$saturation = $values['minecraft:player.saturation'] ?? null;
		if ($health !== null || $food !== null || $saturation !== null) {
			$session->updateHealth($health, $food === null ? null : (int) $food, $saturation);
		}
		$progress = $values['minecraft:player.experience'] ?? null;
		$level = $values['minecraft:player.level'] ?? null;
		if ($progress !== null || $level !== null) {
			$session->updateExperience($progress, $level === null ? null : (int) $level);
		}
	}
}
