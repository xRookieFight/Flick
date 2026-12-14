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

use flick\protocol\JavaProtocol;
use flick\protocol\PacketWriter;
use flick\session\GameSession;
use flick\translator\BedrockTranslator;
use pocketmine\network\mcpe\protocol\DataPacket;
use pocketmine\network\mcpe\protocol\MobEquipmentPacket;
use pocketmine\network\mcpe\protocol\types\inventory\ContainerIds;

/**
 * Our own held slot. Other mobs' equipment needs item data on entities, which is not done yet.
 *
 * @implements BedrockTranslator<MobEquipmentPacket>
 */
final class MobEquipmentTranslator implements BedrockTranslator
{
	public function translate(GameSession $session, DataPacket $packet) : void
	{
		if (!$session->isOwnRuntimeId($packet->actorRuntimeId) || $packet->windowId !== ContainerIds::INVENTORY) {
			return;
		}
		if ($packet->hotbarSlot < 0 || $packet->hotbarSlot > 8 || $packet->hotbarSlot === $session->getHotbarSlot()) {
			return;
		}
		$session->setHotbarSlot($packet->hotbarSlot);
		$session->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_SET_HELD_SLOT))->varInt($packet->hotbarSlot));
	}
}
