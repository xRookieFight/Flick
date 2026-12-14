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

final class PlayerCommandTranslator implements JavaTranslator
{
	private const START_SPRINTING = 1;
	private const STOP_SPRINTING = 2;

	public function translate(GameSession $session, PacketReader $in) : void
	{
		$in->varInt();
		match ($in->varInt()) {
			self::START_SPRINTING => $session->getMovement()->sprinting = true,
			self::STOP_SPRINTING => $session->getMovement()->sprinting = false,
			default => null,
		};
	}
}
