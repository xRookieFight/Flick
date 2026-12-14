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

namespace flick\translator\bedrock;

use flick\session\GameSession;
use flick\translator\BedrockTranslator;
use pocketmine\network\mcpe\protocol\DataPacket;
use pocketmine\network\mcpe\protocol\GameRulesChangedPacket;
use pocketmine\network\mcpe\protocol\types\BoolGameRule;

/**
 * @implements BedrockTranslator<GameRulesChangedPacket>
 */
final class GameRulesChangedTranslator implements BedrockTranslator
{
	public function translate(GameSession $session, DataPacket $packet) : void
	{
		$daylightCycle = $packet->gameRules['dodaylightcycle'] ?? null;
		if ($daylightCycle instanceof BoolGameRule) {
			$session->setDaylightCycle($daylightCycle->getValue());
		}
	}
}
