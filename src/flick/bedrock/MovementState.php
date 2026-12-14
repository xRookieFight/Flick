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

namespace flick\bedrock;

use pocketmine\math\Vector2;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\PlayerAuthInputPacket;
use pocketmine\network\mcpe\protocol\serializer\BitSet;
use pocketmine\network\mcpe\protocol\types\InputMode;
use pocketmine\network\mcpe\protocol\types\InteractionMode;
use pocketmine\network\mcpe\protocol\types\PlayerAuthInputFlags;
use pocketmine\network\mcpe\protocol\types\PlayerBlockAction;
use pocketmine\network\mcpe\protocol\types\PlayMode;
use function cos;
use function deg2rad;
use function sin;

/**
 * What the Java client told us about its movement, turned into one PlayerAuthInput per tick like a Bedrock client sends.
 */
final class MovementState
{
	/** Bedrock player positions are at eye height. */
	public const EYE_HEIGHT = 1.62;

	public const INPUT_FORWARD = 0x01;
	public const INPUT_BACKWARD = 0x02;
	public const INPUT_LEFT = 0x04;
	public const INPUT_RIGHT = 0x08;
	public const INPUT_JUMP = 0x10;
	public const INPUT_SNEAK = 0x20;

	public Vector3 $position;
	public float $yaw = 0.0;
	public float $pitch = 0.0;
	public bool $onGround = false;
	public bool $horizontalCollision = false;
	public int $input = 0;
	public bool $sprinting = false;
	public bool $flying = false;

	private Vector3 $lastPosition;
	private int $lastInput = 0;
	private bool $lastSprinting = false;
	private bool $lastFlying = false;
	private int $tick = 0;
	/** @var PlayerBlockAction[] */
	private array $blockActions = [];
	private bool $missedSwing = false;

	public function __construct(Vector3 $position)
	{
		$this->position = $position;
		$this->lastPosition = $position;
	}

	public function addBlockAction(PlayerBlockAction $action) : void
	{
		$this->blockActions[] = $action;
	}

	public function missSwing() : void
	{
		$this->missedSwing = true;
	}

	/**
	 * Server moved us, the next input must not report a delta from the old spot.
	 */
	public function teleport(Vector3 $position) : void
	{
		$this->position = $position;
		$this->lastPosition = $position;
	}

	public function build() : PlayerAuthInputPacket
	{
		$flags = new BitSet(PlayerAuthInputFlags::NUMBER_OF_FLAGS);
		$input = $this->input;
		$pressed = $input & ~$this->lastInput;
		$released = $this->lastInput & ~$input;

		$forward = ($input & self::INPUT_FORWARD) !== 0;
		$backward = ($input & self::INPUT_BACKWARD) !== 0;
		$left = ($input & self::INPUT_LEFT) !== 0;
		$right = ($input & self::INPUT_RIGHT) !== 0;
		$flags->set(PlayerAuthInputFlags::UP, $forward);
		$flags->set(PlayerAuthInputFlags::DOWN, $backward);
		$flags->set(PlayerAuthInputFlags::LEFT, $left);
		$flags->set(PlayerAuthInputFlags::RIGHT, $right);
		$flags->set(PlayerAuthInputFlags::UP_LEFT, $forward && $left);
		$flags->set(PlayerAuthInputFlags::UP_RIGHT, $forward && $right);
		$flags->set(PlayerAuthInputFlags::DOWN_LEFT, $backward && $left);
		$flags->set(PlayerAuthInputFlags::DOWN_RIGHT, $backward && $right);

		$jump = ($input & self::INPUT_JUMP) !== 0;
		$flags->set(PlayerAuthInputFlags::JUMPING, $jump);
		$flags->set(PlayerAuthInputFlags::JUMP_DOWN, $jump);
		$flags->set(PlayerAuthInputFlags::JUMP_CURRENT_RAW, $jump);
		$flags->set(PlayerAuthInputFlags::JUMP_PRESSED_RAW, ($pressed & self::INPUT_JUMP) !== 0);
		$flags->set(PlayerAuthInputFlags::JUMP_RELEASED_RAW, ($released & self::INPUT_JUMP) !== 0);
		$flags->set(PlayerAuthInputFlags::START_JUMPING, ($pressed & self::INPUT_JUMP) !== 0 && !$this->flying);
		$flags->set(PlayerAuthInputFlags::WANT_UP, $jump);
		if ($this->flying) {
			$flags->set(PlayerAuthInputFlags::ASCEND, $jump);
		}

		$sneak = ($input & self::INPUT_SNEAK) !== 0;
		$flags->set(PlayerAuthInputFlags::SNEAKING, $sneak);
		$flags->set(PlayerAuthInputFlags::SNEAK_DOWN, $sneak);
		$flags->set(PlayerAuthInputFlags::SNEAK_CURRENT_RAW, $sneak);
		$flags->set(PlayerAuthInputFlags::SNEAK_PRESSED_RAW, ($pressed & self::INPUT_SNEAK) !== 0);
		$flags->set(PlayerAuthInputFlags::SNEAK_RELEASED_RAW, ($released & self::INPUT_SNEAK) !== 0);
		$flags->set(PlayerAuthInputFlags::START_SNEAKING, ($pressed & self::INPUT_SNEAK) !== 0);
		$flags->set(PlayerAuthInputFlags::STOP_SNEAKING, ($released & self::INPUT_SNEAK) !== 0);
		$flags->set(PlayerAuthInputFlags::WANT_DOWN, $sneak);
		if ($this->flying) {
			$flags->set(PlayerAuthInputFlags::DESCEND, $sneak);
		}

		$flags->set(PlayerAuthInputFlags::SPRINTING, $this->sprinting);
		$flags->set(PlayerAuthInputFlags::SPRINT_DOWN, $this->sprinting);
		$flags->set(PlayerAuthInputFlags::START_SPRINTING, $this->sprinting && !$this->lastSprinting);
		$flags->set(PlayerAuthInputFlags::STOP_SPRINTING, !$this->sprinting && $this->lastSprinting);
		$flags->set(PlayerAuthInputFlags::START_FLYING, $this->flying && !$this->lastFlying);
		$flags->set(PlayerAuthInputFlags::STOP_FLYING, !$this->flying && $this->lastFlying);
		$flags->set(PlayerAuthInputFlags::VERTICAL_COLLISION, $this->onGround);
		$flags->set(PlayerAuthInputFlags::HORIZONTAL_COLLISION, $this->horizontalCollision);
		$flags->set(PlayerAuthInputFlags::MISSED_SWING, $this->missedSwing);

		$moveX = ($left ? 1.0 : 0.0) - ($right ? 1.0 : 0.0);
		$moveZ = ($forward ? 1.0 : 0.0) - ($backward ? 1.0 : 0.0);
		$yaw = deg2rad($this->yaw);
		$pitch = deg2rad($this->pitch);
		$camera = new Vector3(-sin($yaw) * cos($pitch), -sin($pitch), cos($yaw) * cos($pitch));
		$eyes = $this->position->add(0, self::EYE_HEIGHT, 0);

		$packet = PlayerAuthInputPacket::create(
			$eyes,
			$this->pitch,
			$this->yaw,
			$this->yaw,
			$moveX,
			$moveZ,
			$flags,
			InputMode::MOUSE_KEYBOARD,
			PlayMode::NORMAL,
			InteractionMode::CROSSHAIR,
			null,
			new Vector2($this->pitch, $this->yaw),
			++$this->tick,
			$this->position->subtractVector($this->lastPosition),
			null,
			null,
			$this->blockActions === [] ? null : $this->blockActions,
			null,
			$moveX,
			$moveZ,
			$camera,
			new Vector2($moveX, $moveZ)
		);

		$this->lastPosition = $this->position;
		$this->lastInput = $input;
		$this->lastSprinting = $this->sprinting;
		$this->lastFlying = $this->flying;
		$this->blockActions = [];
		$this->missedSwing = false;

		return $packet;
	}
}
