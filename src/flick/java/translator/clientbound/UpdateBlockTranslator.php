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
use pocketmine\network\mcpe\protocol\UpdateBlockPacket;

/**
 * @implements BedrockTranslator<UpdateBlockPacket>
 */
final class UpdateBlockTranslator implements BedrockTranslator
{
	public function translate(GameSession $session, DataPacket $packet) : void
	{
		if ($packet->dataLayerId !== UpdateBlockPacket::DATA_LAYER_NORMAL) {
			return;
		}
		$position = $packet->blockPosition;
		$session->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_BLOCK_UPDATE))
			->position($position->getX(), $position->getY(), $position->getZ())
			->varInt($session->toJavaBlockState($packet->blockRuntimeId)));
	}
}
