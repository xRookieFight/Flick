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

namespace flick\translator\bedrock;

use flick\protocol\JavaProtocol;
use flick\protocol\PacketWriter;
use flick\session\GameSession;
use flick\translator\BedrockTranslator;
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
