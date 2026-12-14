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
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\types\BlockPosition;
use pocketmine\network\mcpe\protocol\types\inventory\UseItemTransactionData;

final class UseItemTranslator implements JavaTranslator
{
	public function translate(GameSession $session, PacketReader $in) : void
	{
		$in->varInt();
		$sequence = $in->varInt();

		$session->useItem(UseItemTransactionData::ACTION_CLICK_AIR, new BlockPosition(0, 0, 0), -1, Vector3::zero());
		$session->acknowledgeBlockChange($sequence);
	}
}
