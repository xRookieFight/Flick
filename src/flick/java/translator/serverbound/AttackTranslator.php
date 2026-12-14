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
use pocketmine\network\mcpe\protocol\types\inventory\UseItemOnEntityTransactionData;

/**
 * ATTACK and INTERACT both start with the target, Bedrock tells them apart by the action.
 */
final class AttackTranslator implements JavaTranslator
{
	private const MAIN_HAND = 0;

	public function __construct(private readonly bool $attack)
	{
	}

	public function translate(GameSession $session, PacketReader $in) : void
	{
		$entity = $session->getEntities()->getByJavaId($in->varInt());
		if ($entity === null) {
			return;
		}
		if (!$this->attack && $in->varInt() !== self::MAIN_HAND) {
			return;
		}
		$session->useItemOnEntity(
			$entity->runtimeId,
			$this->attack ? UseItemOnEntityTransactionData::ACTION_ATTACK : UseItemOnEntityTransactionData::ACTION_INTERACT
		);
	}
}
