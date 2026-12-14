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

namespace flick\translator\java;

use flick\protocol\PacketReader;
use flick\session\GameSession;
use flick\translator\JavaTranslator;

final class PlayerAbilitiesTranslator implements JavaTranslator
{
	private const FLYING = 0x02;

	public function translate(GameSession $session, PacketReader $in) : void
	{
		$session->getMovement()->flying = ($in->byte() & self::FLYING) !== 0;
	}
}
