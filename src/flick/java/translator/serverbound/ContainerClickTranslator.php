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

final class ContainerClickTranslator implements JavaTranslator
{
	public function translate(GameSession $session, PacketReader $in) : void
	{
		$window = $in->varInt();
		$in->varInt();
		$slot = $in->short();
		$button = $in->byte();
		// the changed slots and carried item after this are the client prediction, we track our own
		$session->getInventory()->click($window, $slot, $button, $in->varInt());
	}
}
