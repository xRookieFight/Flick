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
use pocketmine\network\mcpe\protocol\ItemRegistryPacket;

/**
 * Item network ids are picked by the server, this is the only place that says which id is which item.
 *
 * @implements BedrockTranslator<ItemRegistryPacket>
 */
final class ItemRegistryTranslator implements BedrockTranslator
{
	public function translate(GameSession $session, DataPacket $packet) : void
	{
		$names = [];
		foreach ($packet->getEntries() as $entry) {
			$names[$entry->getNumericId()] = $entry->getStringId();
		}
		$session->getInventory()->setItemNames($names);
	}
}
