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
		$type = $session->getPlugin()->getEntityMapper()->toJava('minecraft:player');
		if ($type === null || $session->isOwnRuntimeId($packet->actorRuntimeId)) {
			return;
		}
		$session->getEntities()->spawn(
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
	}
}
