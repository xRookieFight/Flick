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
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\DataPacket;
use pocketmine\network\mcpe\protocol\MoveActorDeltaPacket;

/**
 * Despite the name the coordinates are absolute, only the ones that changed are sent.
 *
 * @implements BedrockTranslator<MoveActorDeltaPacket>
 */
final class MoveActorDeltaTranslator implements BedrockTranslator
{
	public function translate(GameSession $session, DataPacket $packet) : void
	{
		$entities = $session->getEntities();
		$entity = $entities->get($packet->actorRuntimeId);
		if ($entity === null) {
			return;
		}
		// the tracked position is at the feet, bring it back to what Bedrock sends before filling in the gaps
		$offset = $entity->player ? GameSession::EYE_HEIGHT : 0.0;
		$position = new Vector3(
			$packet->xPos ?? $entity->position->x,
			$packet->yPos ?? $entity->position->y + $offset,
			$packet->zPos ?? $entity->position->z
		);
		$entities->move(
			$entity,
			$entity->fromBedrockPosition($position),
			$packet->yaw ?? $entity->yaw,
			$packet->pitch ?? $entity->pitch,
			$packet->headYaw ?? $entity->headYaw,
			($packet->flags & MoveActorDeltaPacket::FLAG_GROUND) !== 0
		);
	}
}
