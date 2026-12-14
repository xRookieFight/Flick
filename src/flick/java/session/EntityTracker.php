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

use flick\java\protocol\JavaProtocol;
use flick\java\protocol\PacketWriter;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\types\inventory\ItemStack;
use Ramsey\Uuid\UuidInterface;
use function count;

/**
 * Hands out Java entity ids for Bedrock actors and keeps their last position, MoveActorDelta leaves fields out.
 */
final class EntityTracker
{
	public const SLOT_MAINHAND = 0;
	public const SLOT_OFFHAND = 1;
	public const SLOT_FEET = 2;
	public const SLOT_LEGS = 3;
	public const SLOT_CHEST = 4;
	public const SLOT_HEAD = 5;
	public const SLOT_BODY = 6;

	/** Java entity id 1 is our own player. */
	private int $nextJavaId = 2;
	/** @var array<int, TrackedEntity> by runtime id */
	private array $entities = [];
	/** @var array<int, int> unique id to runtime id */
	private array $uniqueIds = [];
	/** @var array<int, int> Java id to runtime id */
	private array $javaIds = [];

	public function __construct(private readonly GameSession $session)
	{
	}

	public function get(int $runtimeId) : ?TrackedEntity
	{
		return $this->entities[$runtimeId] ?? null;
	}

	public function getByUniqueId(int $uniqueId) : ?TrackedEntity
	{
		$runtimeId = $this->uniqueIds[$uniqueId] ?? null;

		return $runtimeId === null ? null : $this->get($runtimeId);
	}

	public function getByJavaId(int $javaId) : ?TrackedEntity
	{
		$runtimeId = $this->javaIds[$javaId] ?? null;

		return $runtimeId === null ? null : $this->get($runtimeId);
	}

	/**
	 * @param Vector3 $position Java position, at the feet
	 */
	public function spawn(int $runtimeId, int $uniqueId, UuidInterface $uuid, int $javaType, bool $player, Vector3 $position, float $yaw, float $pitch, float $headYaw) : TrackedEntity
	{
		$this->remove($runtimeId);
		$entity = new TrackedEntity($this->nextJavaId++, $runtimeId, $uniqueId, $uuid, $player, $position, $yaw, $pitch, $headYaw);
		$this->entities[$runtimeId] = $entity;
		$this->uniqueIds[$uniqueId] = $runtimeId;
		$this->javaIds[$entity->javaId] = $runtimeId;

		$this->session->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_ADD_ENTITY))
			->varInt($entity->javaId)
			->uuid($uuid)
			->varInt($javaType)
			->double($position->x)
			->double($position->y)
			->double($position->z)
			// low precision velocity, a single zero byte means standing still
			->byte(0)
			->angle($pitch)
			->angle($yaw)
			->angle($headYaw)
			->varInt(0));

		return $entity;
	}

	public function move(TrackedEntity $entity, Vector3 $position, float $yaw, float $pitch, float $headYaw, bool $onGround) : void
	{
		$entity->position = $position;
		$entity->yaw = $yaw;
		$entity->pitch = $pitch;
		$this->session->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_ENTITY_POSITION_SYNC))
			->varInt($entity->javaId)
			->double($position->x)
			->double($position->y)
			->double($position->z)
			->double(0)->double(0)->double(0)
			->float($yaw)
			->float($pitch)
			->bool($onGround));
		if ($headYaw !== $entity->headYaw) {
			$entity->headYaw = $headYaw;
			$this->session->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_ROTATE_HEAD))->varInt($entity->javaId)->angle($headYaw));
		}
	}

	/**
	 * @param array<int, ItemStack> $items by Java equipment slot
	 */
	public function setEquipment(TrackedEntity $entity, array $items) : void
	{
		if (count($items) === 0) {
			return;
		}
		$writer = (new PacketWriter(JavaProtocol::PLAY_C_SET_EQUIPMENT))->varInt($entity->javaId);
		$left = count($items);
		foreach ($items as $slot => $item) {
			// the top bit says another entry follows
			$writer->byte(--$left > 0 ? $slot | 0x80 : $slot);
			$this->session->getInventory()->writeItem($writer, $item);
		}
		$this->session->sendPlay($writer);
	}

	public function remove(int $runtimeId) : void
	{
		$entity = $this->entities[$runtimeId] ?? null;
		if ($entity === null) {
			return;
		}
		unset($this->entities[$runtimeId], $this->uniqueIds[$entity->uniqueId], $this->javaIds[$entity->javaId]);
		$this->session->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_REMOVE_ENTITIES))->varIntArray([$entity->javaId]));
	}
}
