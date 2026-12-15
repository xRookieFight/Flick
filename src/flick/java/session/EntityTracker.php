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
use flick\java\protocol\TextComponent;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\types\entity\ByteMetadataProperty;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataProperties;
use pocketmine\network\mcpe\protocol\types\entity\LongMetadataProperty;
use pocketmine\network\mcpe\protocol\types\entity\MetadataProperty;
use pocketmine\network\mcpe\protocol\types\entity\StringMetadataProperty;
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

	private const DATA_FLAGS = 0;
	private const DATA_CUSTOM_NAME = 2;
	private const DATA_CUSTOM_NAME_VISIBLE = 3;
	private const DATA_POSE = 6;
	private const TYPE_BYTE = 0;
	private const TYPE_OPTIONAL_COMPONENT = 6;
	private const TYPE_BOOLEAN = 8;
	private const TYPE_POSE = 20;
	private const DATA_END = 0xff;

	private const FLAG_ON_FIRE = 0x01;
	private const FLAG_CROUCHING = 0x02;
	private const FLAG_SPRINTING = 0x08;
	private const FLAG_SWIMMING = 0x10;
	private const FLAG_INVISIBLE = 0x20;
	private const FLAG_GLIDING = 0x80;

	private const POSE_STANDING = 0;
	private const POSE_FALL_FLYING = 1;
	private const POSE_SLEEPING = 2;
	private const POSE_SWIMMING = 3;
	private const POSE_CROUCHING = 5;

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

		$this->writeAddEntity($entity, $javaType);

		return $entity;
	}

	private function writeAddEntity(TrackedEntity $entity, int $javaType) : void
	{
		$this->session->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_ADD_ENTITY))
			->varInt($entity->javaId)
			->uuid($entity->uuid)
			->varInt($javaType)
			->double($entity->position->x)
			->double($entity->position->y)
			->double($entity->position->z)
			// low precision velocity, a single zero byte means standing still
			->byte(0)
			->angle($entity->pitch)
			->angle($entity->yaw)
			->angle($entity->headYaw)
			->varInt(0));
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
	 * Only the fields every Java entity has. Players keep their profile name, a custom name would only add a second tag.
	 *
	 * @param array<int, MetadataProperty> $metadata
	 */
	public function setMetadata(TrackedEntity $entity, array $metadata) : void
	{
		$writer = (new PacketWriter(JavaProtocol::PLAY_C_SET_ENTITY_DATA))->varInt($entity->javaId);
		$written = false;

		$flags = $metadata[EntityMetadataProperties::FLAGS] ?? null;
		if ($flags instanceof LongMetadataProperty) {
			$extra = $metadata[EntityMetadataProperties::FLAGS2] ?? null;
			$has = static fn(int $flag) : bool => $flag < 64
				? ($flags->getValue() & (1 << $flag)) !== 0
				: $extra instanceof LongMetadataProperty && ($extra->getValue() & (1 << ($flag - 64))) !== 0;
			$java = ($has(EntityMetadataFlags::ONFIRE) ? self::FLAG_ON_FIRE : 0)
				| ($has(EntityMetadataFlags::SNEAKING) ? self::FLAG_CROUCHING : 0)
				| ($has(EntityMetadataFlags::SPRINTING) ? self::FLAG_SPRINTING : 0)
				| ($has(EntityMetadataFlags::SWIMMING) ? self::FLAG_SWIMMING : 0)
				| ($has(EntityMetadataFlags::INVISIBLE) ? self::FLAG_INVISIBLE : 0)
				| ($has(EntityMetadataFlags::GLIDING) ? self::FLAG_GLIDING : 0);
			$pose = match (true) {
				$has(EntityMetadataFlags::SLEEPING) => self::POSE_SLEEPING,
				$has(EntityMetadataFlags::GLIDING) => self::POSE_FALL_FLYING,
				$has(EntityMetadataFlags::SWIMMING) => self::POSE_SWIMMING,
				$has(EntityMetadataFlags::SNEAKING) => self::POSE_CROUCHING,
				default => self::POSE_STANDING,
			};
			$writer->byte(self::DATA_FLAGS)->varInt(self::TYPE_BYTE)->byte($java)
				->byte(self::DATA_POSE)->varInt(self::TYPE_POSE)->varInt($pose);
			$written = true;
		}

		$name = $metadata[EntityMetadataProperties::NAMETAG] ?? null;
		if (!$entity->player && $name instanceof StringMetadataProperty) {
			$writer->byte(self::DATA_CUSTOM_NAME)->varInt(self::TYPE_OPTIONAL_COMPONENT);
			$name->getValue() === '' ? $writer->bool(false) : $writer->bool(true)->nbt(TextComponent::fromLegacy($name->getValue()));
			$written = true;
		}
		$visible = $metadata[EntityMetadataProperties::ALWAYS_SHOW_NAMETAG] ?? null;
		if (!$entity->player && $visible instanceof ByteMetadataProperty) {
			$writer->byte(self::DATA_CUSTOM_NAME_VISIBLE)->varInt(self::TYPE_BOOLEAN)->bool($visible->getValue() === 1);
			$written = true;
		}

		if ($written) {
			$this->session->sendPlay($writer->byte(self::DATA_END));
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

	/**
	 * Spawns a player entity again so the client picks up a changed tab list profile, its skin is only read at spawn.
	 */
	public function respawnPlayer(UuidInterface $uuid, int $javaType) : void
	{
		foreach ($this->entities as $entity) {
			if ($entity->player && $entity->uuid->equals($uuid)) {
				$this->session->sendPlay((new PacketWriter(JavaProtocol::PLAY_C_REMOVE_ENTITIES))->varIntArray([$entity->javaId]));
				$this->writeAddEntity($entity, $javaType);
				return;
			}
		}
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
