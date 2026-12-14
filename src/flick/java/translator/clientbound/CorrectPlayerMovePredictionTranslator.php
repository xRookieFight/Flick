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
use pocketmine\network\mcpe\protocol\CorrectPlayerMovePredictionPacket;
use pocketmine\network\mcpe\protocol\DataPacket;

/**
 * @implements BedrockTranslator<CorrectPlayerMovePredictionPacket>
 */
final class CorrectPlayerMovePredictionTranslator implements BedrockTranslator
{
	public function translate(GameSession $session, DataPacket $packet) : void
	{
		if ($packet->getPredictionType() !== CorrectPlayerMovePredictionPacket::PREDICTION_TYPE_PLAYER) {
			return;
		}
		$movement = $session->getMovement();
		$session->moveTo($packet->getPosition()->subtract(0, GameSession::EYE_HEIGHT, 0), $movement->yaw, $movement->pitch);
	}
}
