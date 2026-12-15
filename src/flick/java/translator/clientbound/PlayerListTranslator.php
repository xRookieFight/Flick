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

use flick\java\protocol\JavaProtocol;
use flick\java\protocol\PacketWriter;
use flick\java\protocol\TextComponent;
use flick\java\session\GameSession;
use flick\java\translator\BedrockTranslator;
use pocketmine\network\mcpe\protocol\DataPacket;
use pocketmine\network\mcpe\protocol\PlayerListPacket;
use Ramsey\Uuid\UuidInterface;
use function count;
use function preg_replace;
use function substr;

/**
 * The tab list. Java profile names are at most 16 plain characters, the real Bedrock name goes in the display name.
 *
 * @implements BedrockTranslator<PlayerListPacket>
 */
final class PlayerListTranslator implements BedrockTranslator
{
	private const ACTION_ADD_PLAYER = 0x01;
	private const ACTION_UPDATE_GAME_MODE = 0x04;
	private const ACTION_UPDATE_LISTED = 0x08;
	private const ACTION_UPDATE_DISPLAY_NAME = 0x20;

	public function translate(GameSession $session, DataPacket $packet) : void
	{
		$added = [];
		$removed = [];
		foreach ($packet->getEntries() as $entry) {
			if ($entry->type === PlayerListPacket::TYPE_REMOVE) {
				$removed[] = $entry;
			} else {
				$added[] = $entry;
			}
		}

		if ($removed !== []) {
			$writer = (new PacketWriter(JavaProtocol::PLAY_C_PLAYER_INFO_REMOVE))->varInt(count($removed));
			foreach ($removed as $entry) {
				$writer->uuid($entry->uuid);
				$session->unlistPlayer($entry->uuid);
			}
			$session->sendPlay($writer);
		}
		if ($added !== []) {
			$players = [];
			foreach ($added as $entry) {
				$session->listPlayer($entry->uuid, $entry->username, $entry->xboxUserId);
				$players[] = [$entry->uuid, $entry->username, self::properties($session, $entry->username, $entry->xboxUserId)];
			}
			$session->sendPlay(self::addPlayers($players));
		}
	}

	/**
	 * @param list<array{UuidInterface, string, list<array{name: string, value: string, signature: ?string}>}> $players
	 */
	public static function addPlayers(array $players) : PacketWriter
	{
		$writer = (new PacketWriter(JavaProtocol::PLAY_C_PLAYER_INFO_UPDATE))
			->byte(self::ACTION_ADD_PLAYER | self::ACTION_UPDATE_GAME_MODE | self::ACTION_UPDATE_LISTED | self::ACTION_UPDATE_DISPLAY_NAME)
			->varInt(count($players));
		foreach ($players as [$uuid, $username, $properties]) {
			$writer->uuid($uuid)
				->string(self::profileName($username))
				->varInt(count($properties));
			foreach ($properties as $property) {
				$writer->string($property['name'])->string($property['value'])->bool($property['signature'] !== null);
				if ($property['signature'] !== null) {
					$writer->string($property['signature']);
				}
			}
			$writer->varInt(0)
				->varInt(0)
				->bool(true)
				->bool(true)
				->nbt(TextComponent::fromLegacy($username));
		}
		return $writer;
	}

	/**
	 * Only Java players joined through Flick have no xuid, their Mojang skin is already signed.
	 *
	 * @return list<array{name: string, value: string, signature: ?string}>
	 */
	private static function properties(GameSession $session, string $username, string $xuid) : array
	{
		$edition = $session->getEdition();
		if ($xuid === '') {
			return $edition->getProfileProperties($username);
		}
		return $edition->getSkins()?->get($xuid) ?? [];
	}

	public static function profileName(string $username) : string
	{
		$name = substr(preg_replace('/[^A-Za-z0-9_]/', '_', $username) ?? '', 0, 16);

		return $name === '' ? 'Player' : $name;
	}
}
