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
use pocketmine\network\mcpe\protocol\ChunkRadiusUpdatedPacket;
use pocketmine\network\mcpe\protocol\DataPacket;

/**
 * @implements BedrockTranslator<ChunkRadiusUpdatedPacket>
 */
final class ChunkRadiusUpdatedTranslator implements BedrockTranslator
{
	public function translate(GameSession $session, DataPacket $packet) : void
	{
		$session->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_SET_CHUNK_CACHE_RADIUS))->varInt($packet->radius));
	}
}
