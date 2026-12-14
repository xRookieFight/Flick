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
use pocketmine\network\mcpe\protocol\TakeItemActorPacket;

/**
 * Only plays the pickup animation, the server removes the item entity on its own right after.
 *
 * @implements BedrockTranslator<TakeItemActorPacket>
 */
final class TakeItemActorTranslator implements BedrockTranslator
{
	public function translate(GameSession $session, DataPacket $packet) : void
	{
		$entities = $session->getEntities();
		$item = $entities->get($packet->itemActorRuntimeId);
		$collector = $session->isOwnRuntimeId($packet->takerActorRuntimeId)
			? $session->getJavaEntityId()
			: $entities->get($packet->takerActorRuntimeId)?->javaId;
		if ($item === null || $collector === null) {
			return;
		}
		$session->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_TAKE_ITEM_ENTITY))
			->varInt($item->javaId)
			->varInt($collector)
			->varInt(0));
	}
}
