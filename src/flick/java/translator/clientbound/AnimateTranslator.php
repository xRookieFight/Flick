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

use flick\java\protocol\JavaProtocol;
use flick\java\protocol\PacketWriter;
use flick\java\session\GameSession;
use flick\java\translator\BedrockTranslator;
use pocketmine\network\mcpe\protocol\AnimatePacket;
use pocketmine\network\mcpe\protocol\DataPacket;
use pocketmine\network\mcpe\protocol\types\inventory\HandSlot;

/**
 * @implements BedrockTranslator<AnimatePacket>
 */
final class AnimateTranslator implements BedrockTranslator
{
	private const SWING_MAIN_HAND = 0;
	private const WAKE_UP = 2;
	private const SWING_OFF_HAND = 3;
	private const CRITICAL_HIT = 4;
	private const MAGIC_CRITICAL_HIT = 5;

	public function translate(GameSession $session, DataPacket $packet) : void
	{
		$entity = $session->getEntities()->get($packet->actorRuntimeId);
		$action = match ($packet->action) {
			AnimatePacket::ACTION_SWING_ARM => $packet->hand === HandSlot::OFFHAND ? self::SWING_OFF_HAND : self::SWING_MAIN_HAND,
			AnimatePacket::ACTION_STOP_SLEEP => self::WAKE_UP,
			AnimatePacket::ACTION_CRITICAL_HIT => self::CRITICAL_HIT,
			AnimatePacket::ACTION_MAGICAL_CRITICAL_HIT => self::MAGIC_CRITICAL_HIT,
			default => null,
		};
		if ($entity !== null && $action !== null) {
			$session->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_ANIMATE))->varInt($entity->javaId)->byte($action));
		}
	}
}
