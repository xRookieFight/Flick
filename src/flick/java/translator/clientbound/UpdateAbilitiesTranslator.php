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
use pocketmine\network\mcpe\protocol\DataPacket;
use pocketmine\network\mcpe\protocol\types\AbilitiesLayer;
use pocketmine\network\mcpe\protocol\UpdateAbilitiesPacket;

/**
 * Layers are applied in the order the server sent them, a later layer wins for whatever it sets.
 *
 * @implements BedrockTranslator<UpdateAbilitiesPacket>
 */
final class UpdateAbilitiesTranslator implements BedrockTranslator
{
	private const DEFAULT_FLY_SPEED = 0.05;
	private const DEFAULT_WALK_SPEED = 0.1;

	public function translate(GameSession $session, DataPacket $packet) : void
	{
		$data = $packet->getData();
		if (!$session->isOwnUniqueId($data->getTargetActorUniqueId())) {
			return;
		}
		$abilities = [];
		$flySpeed = self::DEFAULT_FLY_SPEED;
		$walkSpeed = self::DEFAULT_WALK_SPEED;
		foreach ($data->getAbilityLayers() as $layer) {
			$abilities = $layer->getBoolAbilities() + $abilities;
			$flySpeed = $layer->getFlySpeed() ?? $flySpeed;
			$walkSpeed = $layer->getWalkSpeed() ?? $walkSpeed;
		}

		$session->setAbilities(
			$abilities[AbilitiesLayer::ABILITY_INVULNERABLE] ?? false,
			$abilities[AbilitiesLayer::ABILITY_FLYING] ?? false,
			$abilities[AbilitiesLayer::ABILITY_ALLOW_FLIGHT] ?? false,
			$abilities[AbilitiesLayer::ABILITY_INFINITE_RESOURCES] ?? false,
			$flySpeed,
			$walkSpeed
		);
	}
}
