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
use pocketmine\network\mcpe\protocol\NetworkChunkPublisherUpdatePacket;

/**
 * @implements BedrockTranslator<NetworkChunkPublisherUpdatePacket>
 */
final class NetworkChunkPublisherUpdateTranslator implements BedrockTranslator
{
	public function translate(GameSession $session, DataPacket $packet) : void
	{
		$session->setChunkCenter($packet->blockPosition->getX() >> 4, $packet->blockPosition->getZ() >> 4);
	}
}
