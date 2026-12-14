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

use flick\java\session\EntityTracker;
use flick\java\session\GameSession;
use flick\java\translator\BedrockTranslator;
use pocketmine\network\mcpe\protocol\DataPacket;
use pocketmine\network\mcpe\protocol\MobArmorEquipmentPacket;

/**
 * Armor of other entities, ours comes through the inventory.
 *
 * @implements BedrockTranslator<MobArmorEquipmentPacket>
 */
final class MobArmorEquipmentTranslator implements BedrockTranslator
{
	public function translate(GameSession $session, DataPacket $packet) : void
	{
		$entities = $session->getEntities();
		$entity = $entities->get($packet->actorRuntimeId);
		if ($entity === null) {
			return;
		}
		$entities->setEquipment($entity, [
			EntityTracker::SLOT_HEAD => $packet->head->getItemStack(),
			EntityTracker::SLOT_CHEST => $packet->chest->getItemStack(),
			EntityTracker::SLOT_LEGS => $packet->legs->getItemStack(),
			EntityTracker::SLOT_FEET => $packet->feet->getItemStack(),
			EntityTracker::SLOT_BODY => $packet->body->getItemStack(),
		]);
	}
}
