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
use pocketmine\network\mcpe\protocol\AddPlayerPacket;
use pocketmine\network\mcpe\protocol\DataPacket;

/**
 * The Java client only spawns players it has a tab list entry for, PlayerList comes first on Bedrock too.
 *
 * @implements BedrockTranslator<AddPlayerPacket>
 */
final class AddPlayerTranslator implements BedrockTranslator
{
	public function translate(GameSession $session, DataPacket $packet) : void
	{
		$type = $session->getEdition()->getEntityMapper()->toJava('minecraft:player');
		if ($type === null || $session->isOwnRuntimeId($packet->actorRuntimeId)) {
			return;
		}
		$entity = $session->getEntities()->spawn(
			$packet->actorRuntimeId,
			$packet->abilities->getTargetActorUniqueId(),
			$packet->uuid,
			$type,
			true,
			$packet->position->subtract(0, GameSession::EYE_HEIGHT, 0),
			$packet->yaw,
			$packet->pitch,
			$packet->headYaw
		);
		$session->getEntities()->setMetadata($entity, $packet->metadata);
	}
}
