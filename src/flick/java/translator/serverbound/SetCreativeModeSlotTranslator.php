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

final class SetCreativeModeSlotTranslator implements JavaTranslator
{
	public function translate(GameSession $session, PacketReader $in) : void
	{
		$slot = $in->short();
		$count = $in->varInt();
		// the component patch after the id only matters for items the creative menu does not have anyway
		$session->getInventory()->setCreativeSlot($slot, $count > 0 ? $in->varInt() : null, $count);
	}
}
