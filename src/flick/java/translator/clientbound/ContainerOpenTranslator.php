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
use pocketmine\network\mcpe\protocol\ContainerClosePacket;
use pocketmine\network\mcpe\protocol\ContainerOpenPacket;
use pocketmine\network\mcpe\protocol\DataPacket;
use pocketmine\network\mcpe\protocol\types\inventory\WindowTypes;

/**
 * @implements BedrockTranslator<ContainerOpenPacket>
 */
final class ContainerOpenTranslator implements BedrockTranslator
{
	public function translate(GameSession $session, DataPacket $packet) : void
	{
		// the Java client opens its own inventory without asking, nothing to show for that one
		if ($packet->windowType === WindowTypes::INVENTORY) {
			return;
		}
		if (!$session->getInventory()->openContainer($packet->windowId, $packet->windowType)) {
			$session->getClient()->sendPacket(ContainerClosePacket::create($packet->windowId, $packet->windowType, false));
		}
	}
}
