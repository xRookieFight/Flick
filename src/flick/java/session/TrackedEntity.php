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

namespace flick\java\session;

use pocketmine\math\Vector3;
use Ramsey\Uuid\UuidInterface;

/**
 * A Bedrock actor the Java client knows about. Positions are Java ones, at the feet.
 */
final class TrackedEntity
{
	public function __construct(
		public readonly int $javaId,
		public readonly int $runtimeId,
		public readonly int $uniqueId,
		public readonly UuidInterface $uuid,
		public readonly bool $player,
		public Vector3 $position,
		public float $yaw,
		public float $pitch,
		public float $headYaw
	) {
	}

	/**
	 * Bedrock sends players at eye height and everything else at the feet.
	 */
	public function fromBedrockPosition(Vector3 $position) : Vector3
	{
		return $this->player ? $position->subtract(0, GameSession::EYE_HEIGHT, 0) : $position;
	}
}
