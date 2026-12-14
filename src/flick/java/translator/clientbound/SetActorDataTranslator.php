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
use pocketmine\network\mcpe\protocol\SetActorDataPacket;

/**
 * @implements BedrockTranslator<SetActorDataPacket>
 */
final class SetActorDataTranslator implements BedrockTranslator
{
	public function translate(GameSession $session, DataPacket $packet) : void
	{
		$entities = $session->getEntities();
		$entity = $entities->get($packet->actorRuntimeId);
		if ($entity !== null) {
			$entities->setMetadata($entity, $packet->metadata);
		}
	}
}
