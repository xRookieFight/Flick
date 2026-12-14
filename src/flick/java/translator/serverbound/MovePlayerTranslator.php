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
use pocketmine\math\Vector3;

/**
 * The four MOVE_PLAYER packets, they only differ in which fields are present. The next PlayerAuthInput carries the result.
 */
final class MovePlayerTranslator implements JavaTranslator
{
	private const FLAG_ON_GROUND = 0x01;
	private const FLAG_HORIZONTAL_COLLISION = 0x02;

	public function __construct(
		private readonly bool $hasPosition,
		private readonly bool $hasRotation
	) {
	}

	public function translate(GameSession $session, PacketReader $in) : void
	{
		$position = $this->hasPosition ? new Vector3($in->double(), $in->double(), $in->double()) : null;
		$rotation = $this->hasRotation ? [$in->float(), $in->float()] : null;
		$flags = $in->byte();

		$movement = $session->getMovement();
		$movement->onGround = ($flags & self::FLAG_ON_GROUND) !== 0;
		$movement->horizontalCollision = ($flags & self::FLAG_HORIZONTAL_COLLISION) !== 0;
		// whatever the client sends before it accepted our teleport is from the old spot
		if ($session->isAwaitingTeleport()) {
			return;
		}
		if ($rotation !== null) {
			[$movement->yaw, $movement->pitch] = $rotation;
		}
		if ($position !== null) {
			$movement->position = $position;
			$session->updateChunkCenter();
		}
	}
}
