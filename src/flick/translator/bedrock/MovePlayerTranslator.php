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
use pocketmine\network\mcpe\protocol\MovePlayerPacket;

/**
 * Only our own player for now, any MovePlayer for us means the server put us somewhere.
 *
 * @implements BedrockTranslator<MovePlayerPacket>
 */
final class MovePlayerTranslator implements BedrockTranslator
{
	public function translate(GameSession $session, DataPacket $packet) : void
	{
		if ($session->isOwnRuntimeId($packet->actorRuntimeId)) {
			$session->moveTo($packet->position->subtract(0, GameSession::EYE_HEIGHT, 0), $packet->yaw, $packet->pitch);
		}
	}
}
