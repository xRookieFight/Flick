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
use pocketmine\network\mcpe\protocol\types\BlockPosition;
use pocketmine\network\mcpe\protocol\types\PlayerAction;
use pocketmine\network\mcpe\protocol\types\PlayerBlockAction;

/**
 * Block digging. Java faces use the same numbers as Bedrock ones.
 */
final class PlayerActionTranslator implements JavaTranslator
{
	private const START_DESTROY = 0;
	private const ABORT_DESTROY = 1;
	private const STOP_DESTROY = 2;

	public function translate(GameSession $session, PacketReader $in) : void
	{
		$action = $in->varInt();
		$block = new BlockPosition(...$in->position());
		$face = $in->byte();
		$sequence = $in->varInt();

		$movement = $session->getMovement();
		switch ($action) {
			case self::START_DESTROY:
				$movement->addBlockAction(new PlayerBlockAction(PlayerAction::START_BREAK, $block, $face));
				// creative breaks right away, Java never sends a STOP for it
				if ($session->getGameMode() === 1) {
					$movement->addBlockAction(new PlayerBlockAction(PlayerAction::PREDICT_DESTROY_BLOCK, $block, $face));
				}
				break;
			case self::ABORT_DESTROY:
				$movement->addBlockAction(new PlayerBlockAction(PlayerAction::ABORT_BREAK, $block, $face));
				break;
			case self::STOP_DESTROY:
				$movement->addBlockAction(new PlayerBlockAction(PlayerAction::PREDICT_DESTROY_BLOCK, $block, $face));
				break;
			default:
				return;
		}
		$session->acknowledgeBlockChange($sequence);
	}
}
