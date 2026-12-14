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

namespace flick\translator;

use flick\protocol\JavaProtocol;
use flick\translator\bedrock\AddActorTranslator;
use flick\translator\bedrock\AddPlayerTranslator;
use flick\translator\bedrock\AnimateTranslator;
use flick\translator\bedrock\AvailableCommandsTranslator;
use flick\translator\bedrock\ChangeDimensionTranslator;
use flick\translator\bedrock\ChunkRadiusUpdatedTranslator;
use flick\translator\bedrock\CorrectPlayerMovePredictionTranslator;
use flick\translator\bedrock\DeathInfoTranslator;
use flick\translator\bedrock\GameRulesChangedTranslator;
use flick\translator\bedrock\InventoryContentTranslator;
use flick\translator\bedrock\InventorySlotTranslator;
use flick\translator\bedrock\ItemRegistryTranslator;
use flick\translator\bedrock\LevelChunkTranslator;
use flick\translator\bedrock\MobEquipmentTranslator;
use flick\translator\bedrock\MoveActorAbsoluteTranslator;
use flick\translator\bedrock\MoveActorDeltaTranslator;
use flick\translator\bedrock\MovePlayerTranslator;
use flick\translator\bedrock\NetworkChunkPublisherUpdateTranslator;
use flick\translator\bedrock\PlayerActionTranslator;
use flick\translator\bedrock\PlayerListTranslator;
use flick\translator\bedrock\PlayStatusTranslator;
use flick\translator\bedrock\RemoveActorTranslator;
use flick\translator\bedrock\RespawnTranslator;
use flick\translator\bedrock\SetPlayerGameTypeTranslator;
use flick\translator\bedrock\SetTimeTranslator;
use flick\translator\bedrock\SetTitleTranslator;
use flick\translator\bedrock\StartGameTranslator;
use flick\translator\bedrock\TextTranslator;
use flick\translator\bedrock\UpdateAbilitiesTranslator;
use flick\translator\bedrock\UpdateAttributesTranslator;
use flick\translator\bedrock\UpdateBlockTranslator;
use flick\translator\java\AcceptTeleportationTranslator;
use flick\translator\java\AttackTranslator;
use flick\translator\java\ChatCommandTranslator;
use flick\translator\java\ChatTranslator;
use flick\translator\java\ClientCommandTranslator;
use flick\translator\java\MovePlayerTranslator as JavaMovePlayerTranslator;
use flick\translator\java\PlayerAbilitiesTranslator;
use flick\translator\java\PlayerActionTranslator as JavaPlayerActionTranslator;
use flick\translator\java\PlayerCommandTranslator;
use flick\translator\java\PlayerInputTranslator;
use flick\translator\java\SetCarriedItemTranslator;
use flick\translator\java\SwingTranslator;
use flick\translator\java\UseItemOnTranslator;
use flick\translator\java\UseItemTranslator;
use pocketmine\network\mcpe\protocol\AddActorPacket;
use pocketmine\network\mcpe\protocol\AddPlayerPacket;
use pocketmine\network\mcpe\protocol\AnimatePacket;
use pocketmine\network\mcpe\protocol\AvailableCommandsPacket;
use pocketmine\network\mcpe\protocol\ChangeDimensionPacket;
use pocketmine\network\mcpe\protocol\ChunkRadiusUpdatedPacket;
use pocketmine\network\mcpe\protocol\CorrectPlayerMovePredictionPacket;
use pocketmine\network\mcpe\protocol\DataPacket;
use pocketmine\network\mcpe\protocol\DeathInfoPacket;
use pocketmine\network\mcpe\protocol\GameRulesChangedPacket;
use pocketmine\network\mcpe\protocol\InventoryContentPacket;
use pocketmine\network\mcpe\protocol\InventorySlotPacket;
use pocketmine\network\mcpe\protocol\ItemRegistryPacket;
use pocketmine\network\mcpe\protocol\LevelChunkPacket;
use pocketmine\network\mcpe\protocol\MobEquipmentPacket;
use pocketmine\network\mcpe\protocol\MoveActorAbsolutePacket;
use pocketmine\network\mcpe\protocol\MoveActorDeltaPacket;
use pocketmine\network\mcpe\protocol\MovePlayerPacket;
use pocketmine\network\mcpe\protocol\NetworkChunkPublisherUpdatePacket;
use pocketmine\network\mcpe\protocol\PlayerActionPacket;
use pocketmine\network\mcpe\protocol\PlayerListPacket;
use pocketmine\network\mcpe\protocol\PlayStatusPacket;
use pocketmine\network\mcpe\protocol\RemoveActorPacket;
use pocketmine\network\mcpe\protocol\RespawnPacket;
use pocketmine\network\mcpe\protocol\SetPlayerGameTypePacket;
use pocketmine\network\mcpe\protocol\SetTimePacket;
use pocketmine\network\mcpe\protocol\SetTitlePacket;
use pocketmine\network\mcpe\protocol\StartGamePacket;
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
		$translators->registerBedrock(MoveActorAbsolutePacket::class, new MoveActorAbsoluteTranslator());
		$translators->registerBedrock(MoveActorDeltaPacket::class, new MoveActorDeltaTranslator());
		$translators->registerBedrock(AnimatePacket::class, new AnimateTranslator());
		$translators->registerBedrock(ItemRegistryPacket::class, new ItemRegistryTranslator());
		$translators->registerBedrock(InventoryContentPacket::class, new InventoryContentTranslator());
		$translators->registerBedrock(InventorySlotPacket::class, new InventorySlotTranslator());
		$translators->registerBedrock(MobEquipmentPacket::class, new MobEquipmentTranslator());
		$translators->registerBedrock(SetTimePacket::class, new SetTimeTranslator());
		$translators->registerBedrock(GameRulesChangedPacket::class, new GameRulesChangedTranslator());
		$translators->registerBedrock(SetTitlePacket::class, new SetTitleTranslator());
		$translators->registerBedrock(UpdateAttributesPacket::class, new UpdateAttributesTranslator());
		$translators->registerBedrock(DeathInfoPacket::class, new DeathInfoTranslator());
		$translators->registerBedrock(RespawnPacket::class, new RespawnTranslator());
		$translators->registerBedrock(ChangeDimensionPacket::class, new ChangeDimensionTranslator());
		$translators->registerBedrock(PlayerActionPacket::class, new PlayerActionTranslator());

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
