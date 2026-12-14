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
use flick\java\session\GameSession;
use flick\java\translator\BedrockTranslator;
use pocketmine\network\mcpe\protocol\AvailableCommandsPacket;
use pocketmine\network\mcpe\protocol\DataPacket;
use function count;
use function preg_match;
use function strtolower;

/**
 * Builds a brigadier tree that knows every command name, alias and the values of first parameter enums. Everything
 * after that is one greedy string, the Bedrock server does the real parsing.
 *
 * @implements BedrockTranslator<AvailableCommandsPacket>
 */
final class AvailableCommandsTranslator implements BedrockTranslator
{
	private const NODE_ROOT = 0;
	private const NODE_LITERAL = 1;
	private const NODE_ARGUMENT = 2;
	private const NODE_TYPE_MASK = 0x03;
	private const NODE_EXECUTABLE = 0x04;

	private const PARSER_STRING = 5;
	private const STRING_GREEDY = 2;

	private const ENUM_MASK = 0xffff;

	/** brigadier literals can't hold spaces and the client chokes on odd characters */
	private const VALID_LITERAL = '/^[a-z0-9_.:\-]+$/';

	public function translate(GameSession $session, DataPacket $packet) : void
	{
		/** @var array<int, array{int, int[], ?string}> $nodes flags, children, name */
		$nodes = [[self::NODE_ROOT, [], null]];
		$nodes[] = [self::NODE_ARGUMENT | self::NODE_EXECUTABLE, [], 'args'];
		$arguments = 1;

		$seen = [];
		foreach ($packet->commandData as $command) {
			$names = [$command->getName(), ...$this->enumValues($packet, $command->getAliasEnumIndex())];
			$subcommands = $this->firstEnumValues($packet, $command->getOverloads());
			foreach ($names as $name) {
				$name = strtolower($name);
				if (isset($seen[$name]) || preg_match(self::VALID_LITERAL, $name) !== 1) {
					continue;
				}
				$seen[$name] = true;
				$node = count($nodes);
				$nodes[] = [self::NODE_LITERAL | self::NODE_EXECUTABLE, [], $name];
				$nodes[0][1][] = $node;
				foreach ($subcommands as $subcommand) {
					$nodes[$node][1][] = count($nodes);
					$nodes[] = [self::NODE_LITERAL | self::NODE_EXECUTABLE, [$arguments], $subcommand];
				}
				$nodes[$node][1][] = $arguments;
			}
		}

		$writer = (new PacketWriter(JavaProtocol::PLAY_C_COMMANDS))->varInt(count($nodes));
		foreach ($nodes as [$flags, $children, $name]) {
			$writer->byte($flags)->varIntArray($children);
			if ($name !== null) {
				$writer->string($name);
			}
			if (($flags & self::NODE_TYPE_MASK) === self::NODE_ARGUMENT) {
				$writer->varInt(self::PARSER_STRING)->varInt(self::STRING_GREEDY);
			}
		}
		$session->sendPlay($writer->varInt(0));
	}

	/**
	 * @return string[]
	 */
	private function enumValues(AvailableCommandsPacket $packet, int $index) : array
	{
		$enum = $packet->enums[$index] ?? null;
		if ($enum === null) {
			return [];
		}
		$values = [];
		foreach ($enum->getValueIndexes() as $valueIndex) {
			if (isset($packet->enumValues[$valueIndex])) {
				$values[] = $packet->enumValues[$valueIndex];
			}
		}

		return $values;
	}

	/**
	 * @return array<string, string>
	 */
	private function firstEnumValues(AvailableCommandsPacket $packet, array $overloads) : array
	{
		$values = [];
		foreach ($overloads as $overload) {
			$type = ($overload->getParameters()[0] ?? null)?->getTypeInfo() ?? 0;
			if (($type & AvailableCommandsPacket::ARG_FLAG_ENUM) === 0 || ($type & AvailableCommandsPacket::ARG_FLAG_SOFT_ENUM) !== 0) {
				continue;
			}
			foreach ($this->enumValues($packet, $type & self::ENUM_MASK) as $value) {
				$value = strtolower($value);
				if (preg_match(self::VALID_LITERAL, $value) === 1) {
					$values[$value] = $value;
				}
			}
		}

		return $values;
	}
}
