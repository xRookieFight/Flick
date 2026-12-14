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
use pocketmine\network\mcpe\protocol\AddActorPacket;
use pocketmine\network\mcpe\protocol\DataPacket;
use Ramsey\Uuid\Uuid;

/**
 * Actors without a Java counterpart are left out, the client would not know what to draw.
 *
 * @implements BedrockTranslator<AddActorPacket>
 */
final class AddActorTranslator implements BedrockTranslator
{
	public function translate(GameSession $session, DataPacket $packet) : void
	{
		$type = $session->getPlugin()->getEntityMapper()->toJava($packet->type);
		if ($type === null) {
			$session->getPlugin()->getLogger()->debug("[Flick] No Java entity for $packet->type");

			return;
		}
		$session->getEntities()->spawn(
			$packet->actorRuntimeId,
			$packet->actorUniqueId,
			Uuid::uuid4(),
			$type,
			false,
			$packet->position,
			$packet->yaw,
			$packet->pitch,
			$packet->headYaw
		);
	}
}
