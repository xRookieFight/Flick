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
use pocketmine\network\mcpe\protocol\DataPacket;
use pocketmine\network\mcpe\protocol\StopSoundPacket;

/**
 * @implements BedrockTranslator<StopSoundPacket>
 */
final class StopSoundTranslator implements BedrockTranslator
{
	private const FLAG_SOUND = 0x02;

	public function translate(GameSession $session, DataPacket $packet) : void
	{
		if ($packet->stopAll) {
			$session->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_STOP_SOUND))->byte(0));
			return;
		}
		$sound = $session->getEdition()->getSoundMapper()->toJava($packet->soundName);
		if ($sound !== null) {
			$session->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_STOP_SOUND))->byte(self::FLAG_SOUND)->string($sound[0]));
		}
	}
}
