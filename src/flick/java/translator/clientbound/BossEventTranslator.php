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
use pocketmine\network\mcpe\protocol\BossEventPacket;
use pocketmine\network\mcpe\protocol\DataPacket;

/**
 * @implements BedrockTranslator<BossEventPacket>
 */
final class BossEventTranslator implements BedrockTranslator
{
	public function translate(GameSession $session, DataPacket $packet) : void
	{
		$bars = $session->getBossBars();
		$id = $packet->bossActorUniqueId;
		match ($packet->eventType) {
			BossEventPacket::TYPE_SHOW => $bars->show($id, $packet->title, $packet->healthPercent, $packet->darkenScreen, $packet->color, $packet->overlay),
			BossEventPacket::TYPE_HIDE => $bars->hide($id),
			BossEventPacket::TYPE_HEALTH_PERCENT => $bars->setHealth($id, $packet->healthPercent),
			BossEventPacket::TYPE_TITLE => $bars->setTitle($id, $packet->title),
			BossEventPacket::TYPE_PROPERTIES => $bars->setStyle($id, $packet->color, $packet->overlay),
			default => null,
		};
	}
}
