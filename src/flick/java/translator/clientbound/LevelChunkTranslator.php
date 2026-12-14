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
use flick\bedrock\world\ChunkDecodeException;
use pocketmine\network\mcpe\protocol\DataPacket;
use pocketmine\network\mcpe\protocol\LevelChunkPacket;

/**
 * Subchunk requests and the blob cache are not supported, servers behind AquaRelay send full columns.
 *
 * @implements BedrockTranslator<LevelChunkPacket>
 */
final class LevelChunkTranslator implements BedrockTranslator
{
	public function translate(GameSession $session, DataPacket $packet) : void
	{
		$logger = $session->getEdition()->getLogger();
		if ($packet->isClientSubChunkRequestEnabled() || $packet->isCacheEnabled() || $packet->getDimensionId() !== $session->getDimension()) {
			$logger->debug('[Flick] Skipping a chunk the server sent in a form we do not read');

			return;
		}
		$position = $packet->getChunkPosition();
		try {
			$data = $session->getChunks()->translate($position->getX(), $position->getZ(), $session->getDimension(), $packet->getSubChunkCount(), $packet->getExtraPayload());
		} catch (ChunkDecodeException $e) {
			$logger->debug("[Flick] Bad chunk {$position->getX()} {$position->getZ()}: {$e->getMessage()}");

			return;
		}
		$session->sendPlay($data);
	}
}
