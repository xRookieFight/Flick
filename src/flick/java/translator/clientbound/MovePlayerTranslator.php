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
use pocketmine\network\mcpe\protocol\MovePlayerPacket;

/**
 * For our own player any MovePlayer means the server put us somewhere, everyone else just moves.
 *
 * @implements BedrockTranslator<MovePlayerPacket>
 */
final class MovePlayerTranslator implements BedrockTranslator
{
	public function translate(GameSession $session, DataPacket $packet) : void
	{
		$position = $packet->position->subtract(0, GameSession::EYE_HEIGHT, 0);
		if ($session->isOwnRuntimeId($packet->actorRuntimeId)) {
			$session->moveTo($position, $packet->yaw, $packet->pitch);

			return;
		}
		$entities = $session->getEntities();
		$entity = $entities->get($packet->actorRuntimeId);
		if ($entity !== null) {
			$entities->move($entity, $position, $packet->yaw, $packet->pitch, $packet->headYaw, $packet->onGround);
		}
	}
}
