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

namespace flick\java\translator;

use flick\java\protocol\JavaProtocol;
use flick\java\translator\clientbound\AddActorTranslator;
use flick\java\translator\clientbound\AddItemActorTranslator;
use flick\java\translator\clientbound\AddPlayerTranslator;
use flick\java\translator\clientbound\AnimateTranslator;
use flick\java\translator\clientbound\AvailableCommandsTranslator;
use flick\java\translator\clientbound\BossEventTranslator;
use flick\java\translator\clientbound\ChangeDimensionTranslator;
use flick\java\translator\clientbound\ChunkRadiusUpdatedTranslator;
use flick\java\translator\clientbound\CloseFormTranslator;
use flick\java\translator\clientbound\ContainerCloseTranslator;
use flick\java\translator\clientbound\ContainerOpenTranslator;
use flick\java\translator\clientbound\CorrectPlayerMovePredictionTranslator;
use flick\java\translator\clientbound\CreativeContentTranslator;
use flick\java\translator\clientbound\DeathInfoTranslator;
use flick\java\translator\clientbound\GameRulesChangedTranslator;
use flick\java\translator\clientbound\InventoryContentTranslator;
use flick\java\translator\clientbound\InventorySlotTranslator;
use flick\java\translator\clientbound\ItemRegistryTranslator;
use flick\java\translator\clientbound\ItemStackResponseTranslator;
use flick\java\translator\clientbound\LevelSoundEventTranslator;
use flick\java\translator\clientbound\LevelChunkTranslator;
use flick\java\translator\clientbound\LevelEventTranslator;
use flick\java\translator\clientbound\MobArmorEquipmentTranslator;
use flick\java\translator\clientbound\MobEquipmentTranslator;
use flick\java\translator\clientbound\ModalFormRequestTranslator;
use flick\java\translator\clientbound\MoveActorAbsoluteTranslator;
use flick\java\translator\clientbound\MoveActorDeltaTranslator;
use flick\java\translator\clientbound\MovePlayerTranslator;
use flick\java\translator\clientbound\NetworkChunkPublisherUpdateTranslator;
use flick\java\translator\clientbound\PlayerActionTranslator;
use flick\java\translator\clientbound\PlayerListTranslator;
use flick\java\translator\clientbound\PlaySoundTranslator;
use flick\java\translator\clientbound\PlayStatusTranslator;
use flick\java\translator\clientbound\RemoveActorTranslator;
use flick\java\translator\clientbound\RemoveObjectiveTranslator;
use flick\java\translator\clientbound\RespawnTranslator;
use flick\java\translator\clientbound\SetPlayerGameTypeTranslator;
use flick\java\translator\clientbound\SetActorDataTranslator;
use flick\java\translator\clientbound\SetDisplayObjectiveTranslator;
use flick\java\translator\clientbound\SetScoreTranslator;
use flick\java\translator\clientbound\SetTimeTranslator;
use flick\java\translator\clientbound\SetTitleTranslator;
use flick\java\translator\clientbound\SpawnParticleEffectTranslator;
use flick\java\translator\clientbound\TakeItemActorTranslator;
use flick\java\translator\clientbound\StartGameTranslator;
use flick\java\translator\clientbound\StopSoundTranslator;
use flick\java\translator\clientbound\TextTranslator;
use flick\java\translator\clientbound\UpdateAbilitiesTranslator;
use flick\java\translator\clientbound\UpdateAttributesTranslator;
use flick\java\translator\clientbound\UpdateBlockTranslator;
use flick\java\translator\serverbound\AcceptTeleportationTranslator;
use flick\java\translator\serverbound\AttackTranslator;
use flick\java\translator\serverbound\ChatCommandTranslator;
use flick\java\translator\serverbound\ChatTranslator;
use flick\java\translator\serverbound\ClientCommandTranslator;
use flick\java\translator\serverbound\ContainerClickTranslator;
use flick\java\translator\serverbound\ContainerCloseTranslator as JavaContainerCloseTranslator;
use flick\java\translator\serverbound\CustomClickActionTranslator;
use flick\java\translator\serverbound\MovePlayerTranslator as JavaMovePlayerTranslator;
use flick\java\translator\serverbound\PlayerAbilitiesTranslator;
use flick\java\translator\serverbound\PlayerActionTranslator as JavaPlayerActionTranslator;
use flick\java\translator\serverbound\PlayerCommandTranslator;
use flick\java\translator\serverbound\PlayerInputTranslator;
use flick\java\translator\serverbound\SetCarriedItemTranslator;
use flick\java\translator\serverbound\SetCreativeModeSlotTranslator;
use flick\java\translator\serverbound\SwingTranslator;
use flick\java\translator\serverbound\UseItemOnTranslator;
use flick\java\translator\serverbound\UseItemTranslator;
use pocketmine\network\mcpe\protocol\AddActorPacket;
use pocketmine\network\mcpe\protocol\AddItemActorPacket;
use pocketmine\network\mcpe\protocol\AddPlayerPacket;
use pocketmine\network\mcpe\protocol\AnimatePacket;
use pocketmine\network\mcpe\protocol\AvailableCommandsPacket;
use pocketmine\network\mcpe\protocol\BossEventPacket;
use pocketmine\network\mcpe\protocol\ChangeDimensionPacket;
use pocketmine\network\mcpe\protocol\ChunkRadiusUpdatedPacket;
use pocketmine\network\mcpe\protocol\ClientboundCloseFormPacket;
use pocketmine\network\mcpe\protocol\ContainerClosePacket;
use pocketmine\network\mcpe\protocol\ContainerOpenPacket;
use pocketmine\network\mcpe\protocol\CorrectPlayerMovePredictionPacket;
use pocketmine\network\mcpe\protocol\CreativeContentPacket;
use pocketmine\network\mcpe\protocol\DataPacket;
use pocketmine\network\mcpe\protocol\DeathInfoPacket;
use pocketmine\network\mcpe\protocol\GameRulesChangedPacket;
use pocketmine\network\mcpe\protocol\InventoryContentPacket;
use pocketmine\network\mcpe\protocol\InventorySlotPacket;
use pocketmine\network\mcpe\protocol\ItemRegistryPacket;
use pocketmine\network\mcpe\protocol\ItemStackResponsePacket;
use pocketmine\network\mcpe\protocol\LevelSoundEventPacket;
use pocketmine\network\mcpe\protocol\LevelChunkPacket;
use pocketmine\network\mcpe\protocol\LevelEventPacket;
use pocketmine\network\mcpe\protocol\MobArmorEquipmentPacket;
use pocketmine\network\mcpe\protocol\MobEquipmentPacket;
use pocketmine\network\mcpe\protocol\ModalFormRequestPacket;
use pocketmine\network\mcpe\protocol\MoveActorAbsolutePacket;
use pocketmine\network\mcpe\protocol\MoveActorDeltaPacket;
use pocketmine\network\mcpe\protocol\MovePlayerPacket;
use pocketmine\network\mcpe\protocol\NetworkChunkPublisherUpdatePacket;
use pocketmine\network\mcpe\protocol\PlayerActionPacket;
use pocketmine\network\mcpe\protocol\PlayerListPacket;
use pocketmine\network\mcpe\protocol\PlaySoundPacket;
use pocketmine\network\mcpe\protocol\PlayStatusPacket;
use pocketmine\network\mcpe\protocol\RemoveActorPacket;
use pocketmine\network\mcpe\protocol\RemoveObjectivePacket;
use pocketmine\network\mcpe\protocol\RespawnPacket;
use pocketmine\network\mcpe\protocol\SetPlayerGameTypePacket;
use pocketmine\network\mcpe\protocol\SetActorDataPacket;
use pocketmine\network\mcpe\protocol\SetDisplayObjectivePacket;
use pocketmine\network\mcpe\protocol\SetScorePacket;
use pocketmine\network\mcpe\protocol\SetTimePacket;
use pocketmine\network\mcpe\protocol\SetTitlePacket;
use pocketmine\network\mcpe\protocol\SpawnParticleEffectPacket;
use pocketmine\network\mcpe\protocol\TakeItemActorPacket;
use pocketmine\network\mcpe\protocol\StartGamePacket;
use pocketmine\network\mcpe\protocol\StopSoundPacket;
use pocketmine\network\mcpe\protocol\TextPacket;
use pocketmine\network\mcpe\protocol\UpdateAbilitiesPacket;
use pocketmine\network\mcpe\protocol\UpdateAttributesPacket;
use pocketmine\network\mcpe\protocol\UpdateBlockPacket;

/**
 * Which translator handles which packet, in both directions.
 */
final class Translators
{
	/** @var array<class-string<DataPacket>, BedrockTranslator> */
	private array $bedrock = [];
	/** @var array<int, JavaTranslator> */
	private array $java = [];

	public static function createDefault() : self
	{
		$translators = new self();

		$translators->registerBedrock(StartGamePacket::class, new StartGameTranslator());
		$translators->registerBedrock(PlayStatusPacket::class, new PlayStatusTranslator());
		$translators->registerBedrock(LevelChunkPacket::class, new LevelChunkTranslator());
		$translators->registerBedrock(UpdateBlockPacket::class, new UpdateBlockTranslator());
		$translators->registerBedrock(NetworkChunkPublisherUpdatePacket::class, new NetworkChunkPublisherUpdateTranslator());
		$translators->registerBedrock(ChunkRadiusUpdatedPacket::class, new ChunkRadiusUpdatedTranslator());
		$translators->registerBedrock(MovePlayerPacket::class, new MovePlayerTranslator());
		$translators->registerBedrock(CorrectPlayerMovePredictionPacket::class, new CorrectPlayerMovePredictionTranslator());
		$translators->registerBedrock(SetPlayerGameTypePacket::class, new SetPlayerGameTypeTranslator());
		$translators->registerBedrock(UpdateAbilitiesPacket::class, new UpdateAbilitiesTranslator());
		$translators->registerBedrock(TextPacket::class, new TextTranslator());
		$translators->registerBedrock(AvailableCommandsPacket::class, new AvailableCommandsTranslator());
		$translators->registerBedrock(PlayerListPacket::class, new PlayerListTranslator());
		$translators->registerBedrock(AddPlayerPacket::class, new AddPlayerTranslator());
		$translators->registerBedrock(AddActorPacket::class, new AddActorTranslator());
		$translators->registerBedrock(RemoveActorPacket::class, new RemoveActorTranslator());
		$translators->registerBedrock(SetActorDataPacket::class, new SetActorDataTranslator());
		$translators->registerBedrock(BossEventPacket::class, new BossEventTranslator());
		$translators->registerBedrock(SetDisplayObjectivePacket::class, new SetDisplayObjectiveTranslator());
		$translators->registerBedrock(RemoveObjectivePacket::class, new RemoveObjectiveTranslator());
		$translators->registerBedrock(SetScorePacket::class, new SetScoreTranslator());
		$translators->registerBedrock(AddItemActorPacket::class, new AddItemActorTranslator());
		$translators->registerBedrock(TakeItemActorPacket::class, new TakeItemActorTranslator());
		$translators->registerBedrock(ModalFormRequestPacket::class, new ModalFormRequestTranslator());
		$translators->registerBedrock(ClientboundCloseFormPacket::class, new CloseFormTranslator());
		$translators->registerBedrock(PlaySoundPacket::class, new PlaySoundTranslator());
		$translators->registerBedrock(StopSoundPacket::class, new StopSoundTranslator());
		$translators->registerBedrock(LevelSoundEventPacket::class, new LevelSoundEventTranslator());
		$translators->registerBedrock(LevelEventPacket::class, new LevelEventTranslator());
		$translators->registerBedrock(SpawnParticleEffectPacket::class, new SpawnParticleEffectTranslator());
		$translators->registerBedrock(MoveActorAbsolutePacket::class, new MoveActorAbsoluteTranslator());
		$translators->registerBedrock(MoveActorDeltaPacket::class, new MoveActorDeltaTranslator());
		$translators->registerBedrock(AnimatePacket::class, new AnimateTranslator());
		$translators->registerBedrock(ItemRegistryPacket::class, new ItemRegistryTranslator());
		$translators->registerBedrock(InventoryContentPacket::class, new InventoryContentTranslator());
		$translators->registerBedrock(InventorySlotPacket::class, new InventorySlotTranslator());
		$translators->registerBedrock(MobEquipmentPacket::class, new MobEquipmentTranslator());
		$translators->registerBedrock(MobArmorEquipmentPacket::class, new MobArmorEquipmentTranslator());
		$translators->registerBedrock(SetTimePacket::class, new SetTimeTranslator());
		$translators->registerBedrock(GameRulesChangedPacket::class, new GameRulesChangedTranslator());
		$translators->registerBedrock(SetTitlePacket::class, new SetTitleTranslator());
		$translators->registerBedrock(UpdateAttributesPacket::class, new UpdateAttributesTranslator());
		$translators->registerBedrock(DeathInfoPacket::class, new DeathInfoTranslator());
		$translators->registerBedrock(RespawnPacket::class, new RespawnTranslator());
		$translators->registerBedrock(ChangeDimensionPacket::class, new ChangeDimensionTranslator());
		$translators->registerBedrock(PlayerActionPacket::class, new PlayerActionTranslator());
		$translators->registerBedrock(ContainerOpenPacket::class, new ContainerOpenTranslator());
		$translators->registerBedrock(ContainerClosePacket::class, new ContainerCloseTranslator());
		$translators->registerBedrock(ItemStackResponsePacket::class, new ItemStackResponseTranslator());
		$translators->registerBedrock(CreativeContentPacket::class, new CreativeContentTranslator());

		$translators->registerJava(JavaProtocol::PLAY_S_ACCEPT_TELEPORTATION, new AcceptTeleportationTranslator());
		$translators->registerJava(JavaProtocol::PLAY_S_MOVE_PLAYER_POS, new JavaMovePlayerTranslator(true, false));
		$translators->registerJava(JavaProtocol::PLAY_S_MOVE_PLAYER_POS_ROT, new JavaMovePlayerTranslator(true, true));
		$translators->registerJava(JavaProtocol::PLAY_S_MOVE_PLAYER_ROT, new JavaMovePlayerTranslator(false, true));
		$translators->registerJava(JavaProtocol::PLAY_S_MOVE_PLAYER_STATUS_ONLY, new JavaMovePlayerTranslator(false, false));
		$translators->registerJava(JavaProtocol::PLAY_S_PLAYER_INPUT, new PlayerInputTranslator());
		$translators->registerJava(JavaProtocol::PLAY_S_PLAYER_COMMAND, new PlayerCommandTranslator());
		$translators->registerJava(JavaProtocol::PLAY_S_PLAYER_ABILITIES, new PlayerAbilitiesTranslator());
		$translators->registerJava(JavaProtocol::PLAY_S_SET_CARRIED_ITEM, new SetCarriedItemTranslator());
		$translators->registerJava(JavaProtocol::PLAY_S_PLAYER_ACTION, new JavaPlayerActionTranslator());
		$translators->registerJava(JavaProtocol::PLAY_S_USE_ITEM_ON, new UseItemOnTranslator());
		$translators->registerJava(JavaProtocol::PLAY_S_USE_ITEM, new UseItemTranslator());
		$translators->registerJava(JavaProtocol::PLAY_S_CHAT, new ChatTranslator());
		$translators->registerJava(JavaProtocol::PLAY_S_CHAT_COMMAND, new ChatCommandTranslator());
		$translators->registerJava(JavaProtocol::PLAY_S_CHAT_COMMAND_SIGNED, new ChatCommandTranslator());
		$translators->registerJava(JavaProtocol::PLAY_S_ATTACK, new AttackTranslator(true));
		$translators->registerJava(JavaProtocol::PLAY_S_INTERACT, new AttackTranslator(false));
		$translators->registerJava(JavaProtocol::PLAY_S_SWING, new SwingTranslator());
		$translators->registerJava(JavaProtocol::PLAY_S_CLIENT_COMMAND, new ClientCommandTranslator());
		$translators->registerJava(JavaProtocol::PLAY_S_CONTAINER_CLOSE, new JavaContainerCloseTranslator());
		$translators->registerJava(JavaProtocol::PLAY_S_CONTAINER_CLICK, new ContainerClickTranslator());
		$translators->registerJava(JavaProtocol::PLAY_S_SET_CREATIVE_MODE_SLOT, new SetCreativeModeSlotTranslator());
		$translators->registerJava(JavaProtocol::PLAY_S_CUSTOM_CLICK_ACTION, new CustomClickActionTranslator());

		return $translators;
	}

	/**
	 * @template T of DataPacket
	 * @param class-string<T>      $packet
	 * @param BedrockTranslator<T> $translator
	 */
	public function registerBedrock(string $packet, BedrockTranslator $translator) : void
	{
		$this->bedrock[$packet] = $translator;
	}

	public function registerJava(int $packetId, JavaTranslator $translator) : void
	{
		$this->java[$packetId] = $translator;
	}

	public function getBedrock(DataPacket $packet) : ?BedrockTranslator
	{
		return $this->bedrock[$packet::class] ?? null;
	}

	public function getJava(int $packetId) : ?JavaTranslator
	{
		return $this->java[$packetId] ?? null;
	}
}
