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
use pocketmine\network\mcpe\protocol\AnimatePacket;

final class SwingTranslator implements JavaTranslator
{
	private const MAIN_HAND = 0;

	public function translate(GameSession $session, PacketReader $in) : void
	{
		$runtimeId = $session->getStartGame()?->actorRuntimeId;
		if ($runtimeId !== null && $in->varInt() === self::MAIN_HAND) {
			$session->getClient()->sendPacket(AnimatePacket::create($runtimeId, AnimatePacket::ACTION_SWING_ARM, 0.0, 'attack'));
		}
	}
}
