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

namespace flick\java\translator\serverbound;

use flick\java\protocol\PacketReader;
use flick\java\session\GameSession;
use flick\java\translator\JavaTranslator;
use pocketmine\network\mcpe\protocol\MobEquipmentPacket;
use pocketmine\network\mcpe\protocol\types\inventory\ContainerIds;

final class SetCarriedItemTranslator implements JavaTranslator
{
	public function translate(GameSession $session, PacketReader $in) : void
	{
		$slot = $in->short();
		$runtimeId = $session->getStartGame()?->actorRuntimeId;
		if ($slot < 0 || $slot >= 9 || $runtimeId === null) {
			return;
		}
		$session->setHotbarSlot($slot);
		$item = $session->getInventory()->getHotbarItem($slot);
		$session->getClient()->sendPacket(MobEquipmentPacket::create($runtimeId, $item, $slot, $slot, ContainerIds::INVENTORY));
	}
}
