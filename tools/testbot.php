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

/**
 * Bare bones Java client for poking a running Flick in offline mode. It logs in, answers what it must and prints
 * what the server sends.
 *
 * php tools/testbot.php [host] [port] [name] [seconds] [actions]
 * actions is a comma separated list run once the player spawned, e.g. "walk,chat:hello,break:1 2 3,place:1 2 3"
 */

use flick\java\network\JavaConnection;
use flick\java\protocol\JavaProtocol;
use flick\java\protocol\PacketReader;
use flick\java\protocol\PacketWriter;
use flick\java\protocol\VarInt;

require dirname(__DIR__) . '/vendor/autoload.php';
$aquaRelay = getenv('AQUARELAY_PATH') ?: dirname(__DIR__, 3) . '/AquaRelay';
$loader = require $aquaRelay . '/vendor/autoload.php';
$loader->unregister();
$loader->register(false);

/**
 * Walks a whole overworld LEVEL_CHUNK_WITH_LIGHT and returns how many non-air blocks it says it has.
 */
function readChunk(PacketReader $in) : int
{
	$in->int();
	$in->int();
	for ($maps = $in->varInt(); $maps > 0; --$maps) {
		$in->varInt();
		$in->get($in->varInt() * 8);
	}
	$sections = new PacketReader($in->byteArray(2097152));
	$nonAir = 0;
	for ($i = 0; $i < 24; ++$i) {
		$nonAir += $sections->short();
		$sections->short();
		foreach ([[4096, 8], [64, 3]] as [$size, $maxIndirect]) {
			$bits = $sections->byte();
			if ($bits === 0) {
				$sections->varInt();
				continue;
			}
			if ($bits <= $maxIndirect) {
				for ($n = $sections->varInt(); $n > 0; --$n) {
					$sections->varInt();
				}
			}
			$perLong = intdiv(64, $bits);
			$sections->get(intdiv($size + $perLong - 1, $perLong) * 8);
		}
	}
	if ($sections->remaining() !== 0) {
		throw new RuntimeException('Chunk sections have ' . $sections->remaining() . ' bytes left over');
	}
	for ($n = $in->varInt(); $n > 0; --$n) {
		throw new RuntimeException('Block entities are not checked yet');
	}
	for ($mask = 0; $mask < 4; ++$mask) {
		$in->get($in->varInt() * 8);
	}
	for ($light = 0; $light < 2; ++$light) {
		for ($n = $in->varInt(); $n > 0; --$n) {
			$in->byteArray();
		}
	}
	if ($in->remaining() !== 0) {
		throw new RuntimeException('Chunk packet has ' . $in->remaining() . ' bytes left over');
	}

	return $nonAir;
}

$host = $argv[1] ?? '127.0.0.1';
$port = (int) ($argv[2] ?? 25565);
$name = $argv[3] ?? 'FlickBot';
$seconds = (float) ($argv[4] ?? 10);
$actions = isset($argv[5]) && $argv[5] !== '' ? explode(',', $argv[5]) : [];

$stream = @stream_socket_client("tcp://$host:$port", $errno, $error, 5);
if ($stream === false) {
	fwrite(STDERR, "Connect failed: $error\n");
	exit(1);
}
$socket = socket_import_stream($stream);
$connection = new JavaConnection($socket, 1);

$send = static function (PacketWriter $packet) use ($connection, $stream) : void {
	$connection->queue($packet->getData());
	fwrite($stream, $connection->getOutput());
	$connection->consumeOutput(strlen($connection->getOutput()));
};

$send((new PacketWriter(JavaProtocol::HANDSHAKE_INTENTION))->varInt(JavaProtocol::VERSION)->string($host)->short($port)->varInt(JavaProtocol::INTENT_LOGIN));
$send((new PacketWriter(JavaProtocol::LOGIN_S_HELLO))->string($name)->uuid(\Ramsey\Uuid\Uuid::uuid4()));

$state = 'login';
$counts = [];
$position = null;
$deadline = microtime(true) + $seconds;
$actionsDone = false;
$resumeAt = 0.0;
$sequence = 0;
stream_set_timeout($stream, 0, 200000);

while (microtime(true) < $deadline && !feof($stream)) {
	$data = fread($stream, 65536);
	if ($data === false || $data === '') {
		continue;
	}
	$unwrapLater = false;
	foreach ($connection->receive($data) as $packet) {
		if ($unwrapLater) {
			// framed before we knew about compression, so the data length is still in front
			$offset = 0;
			$size = VarInt::read($packet, $offset);
			$packet = $size === 0 ? substr($packet, $offset) : zlib_decode(substr($packet, $offset));
		}
		$in = new PacketReader($packet);
		$id = $in->varInt();
		$key = "$state:0x" . dechex($id);
		$counts[$key] = ($counts[$key] ?? 0) + 1;

		if ($state === 'login') {
			switch ($id) {
				case JavaProtocol::LOGIN_C_DISCONNECT:
					echo "Kicked while logging in: ", $in->string(), "\n";
					exit(1);
				case JavaProtocol::LOGIN_C_COMPRESSION:
					$connection->setCompressionThreshold($in->varInt());
					$unwrapLater = true;
					break;
				case JavaProtocol::LOGIN_C_FINISHED:
					echo "Logged in as ", $in->uuid()->toString(), "\n";
					$in->string(16);
					for ($n = $in->varInt(); $n > 0; --$n) {
						$in->string();
						$in->string();
						if ($in->bool()) {
							$in->string();
						}
					}
					$in->uuid();
					if ($in->remaining() !== 0) {
						throw new RuntimeException('LoginFinished has ' . $in->remaining() . ' bytes left over');
					}
					$send(new PacketWriter(JavaProtocol::LOGIN_S_ACKNOWLEDGED));
					$state = 'config';
					$send((new PacketWriter(JavaProtocol::CONFIG_S_CLIENT_INFORMATION))
						->string('en_us')->byte(6)->varInt(0)->bool(true)->byte(0x7f)->varInt(1)->bool(false)->bool(true)->varInt(0));
					break;
			}
			continue;
		}
		if ($state === 'config') {
			switch ($id) {
				case JavaProtocol::CONFIG_C_CUSTOM_PAYLOAD:
					$channel = $in->string();
					echo "Plugin message $channel", $channel === 'minecraft:brand' ? ': ' . $in->string() : '', "\n";
					break;
				case JavaProtocol::CONFIG_C_DISCONNECT:
					echo "Kicked in configuration: ", $in->nbt(), "\n";
					exit(1);
				case JavaProtocol::CONFIG_C_KEEP_ALIVE:
					$send((new PacketWriter(JavaProtocol::CONFIG_S_KEEP_ALIVE))->long($in->long()));
					break;
				case JavaProtocol::CONFIG_C_FINISH:
					echo "Configuration done\n";
					$send(new PacketWriter(JavaProtocol::CONFIG_S_FINISH));
					$state = 'play';
					break;
			}
			continue;
		}
		switch ($id) {
			case JavaProtocol::PLAY_C_DISCONNECT:
				echo "Kicked: ", $in->nbt(), "\n";
				break 3;
			case JavaProtocol::PLAY_C_KEEP_ALIVE:
				$send((new PacketWriter(JavaProtocol::PLAY_S_KEEP_ALIVE))->long($in->long()));
				break;
			case JavaProtocol::PLAY_C_LOGIN:
				echo "Joined world, entity id ", $in->int(), "\n";
				break;
			case JavaProtocol::PLAY_C_PLAYER_POSITION:
				$teleport = $in->varInt();
				$position = [$in->double(), $in->double(), $in->double()];
				printf("Teleported to %.2f %.2f %.2f\n", ...$position);
				$send((new PacketWriter(JavaProtocol::PLAY_S_ACCEPT_TELEPORTATION))->varInt($teleport));
				break;
			case JavaProtocol::PLAY_C_BLOCK_UPDATE:
				[$x, $y, $z] = $in->position();
				echo "Block $x $y $z is now state ", $in->varInt(), "\n";
				break;
			case JavaProtocol::PLAY_C_PLAYER_ABILITIES:
				printf("Abilities 0x%02x fly %.3f walk %.3f\n", $in->byte(), $in->float(), $in->float());
				break;
			case JavaProtocol::PLAY_C_BLOCK_CHANGED_ACK:
				echo "Block change ", $in->varInt(), " acknowledged\n";
				break;
			case JavaProtocol::PLAY_C_SYSTEM_CHAT:
				echo "Chat: ", $in->nbt(), $in->bool() ? ' (action bar)' : '', "\n";
				break;
			case JavaProtocol::PLAY_C_CONTAINER_SET_SLOT:
				$window = $in->varInt();
				$in->varInt();
				$slot = $in->short();
				$count = $in->varInt();
				echo "Window $window slot $slot: ", $count > 0 ? "item {$in->varInt()} x$count" : 'empty', "\n";
				break;
			case JavaProtocol::PLAY_C_CONTAINER_SET_CONTENT:
				$window = $in->varInt();
				$in->varInt();
				$filled = [];
				for ($n = $in->varInt(), $slot = 0; $slot < $n; ++$slot) {
					$count = $in->varInt();
					if ($count > 0) {
						$filled[] = "$slot:{$in->varInt()}x$count";
						for ($patch = $in->varInt() + $in->varInt(); $patch > 0; --$patch) {
							throw new RuntimeException('Item components are not checked yet');
						}
					}
				}
				echo "Window $window content: ", $filled === [] ? 'empty' : implode(' ', $filled), "\n";
				break;
			case JavaProtocol::PLAY_C_COMMANDS:
				$literals = [];
				for ($n = $in->varInt(), $i = 0; $i < $n; ++$i) {
					$flags = $in->byte();
					for ($c = $in->varInt(); $c > 0; --$c) {
						$in->varInt();
					}
					if (($flags & 0x08) !== 0) {
						$in->varInt();
					}
					if (($flags & 0x03) !== 0) {
						$name = $in->string();
						if (($flags & 0x03) === 1) {
							$literals[] = $name;
						}
					}
					if (($flags & 0x03) === 2) {
						$in->varInt();
						$in->varInt();
					}
				}
				$in->varInt();
				echo "Command tree with ", count($literals), " literals, first: ", implode(' ', array_slice($literals, 0, 8)), "\n";
				break;
			case JavaProtocol::PLAY_C_OPEN_SCREEN:
				$openWindow = $in->varInt();
				echo "Opened window $openWindow menu ", $in->varInt(), ": ", $in->nbt(), "\n";
				break;
			case JavaProtocol::PLAY_C_CONTAINER_CLOSE:
				echo "Server closed window ", $in->varInt(), "\n";
				break;
			case JavaProtocol::PLAY_C_SET_TIME:
				$gameTime = $in->long();
				$in->varInt();
				$in->varInt();
				$dayTime = $in->varLong();
				$in->float();
				printf("Time %d, day time %d, rate %.1f\n", $gameTime, $dayTime, $in->float());
				break;
			case JavaProtocol::PLAY_C_SET_HEALTH:
				printf("Health %.1f food %d saturation %.1f\n", $in->float(), $in->varInt(), $in->float());
				break;
			case JavaProtocol::PLAY_C_SET_EXPERIENCE:
				printf("Experience %.2f level %d\n", $in->float(), $in->varInt());
				break;
			case JavaProtocol::PLAY_C_SET_TITLE_TEXT:
			case JavaProtocol::PLAY_C_SET_SUBTITLE_TEXT:
			case JavaProtocol::PLAY_C_SET_ACTION_BAR_TEXT:
				echo "Title packet $id: ", $in->nbt(), "\n";
				break;
			case JavaProtocol::PLAY_C_PLAYER_COMBAT_KILL:
				echo "Died, entity ", $in->varInt(), ": ", $in->nbt(), "\n";
				// same as clicking the respawn button
				$send((new PacketWriter(JavaProtocol::PLAY_S_CLIENT_COMMAND))->varInt(0));
				break;
			case JavaProtocol::PLAY_C_ADD_ENTITY:
				$entityId = $in->varInt();
				$in->uuid();
				echo "Entity $entityId spawned with type ", $in->varInt(), "\n";
				break;
			case JavaProtocol::PLAY_C_SET_ENTITY_DATA:
				$entityId = $in->varInt();
				while (($index = $in->byte()) !== 0xff) {
					$type = $in->varInt();
					if ($type === 0) {
						printf("Entity %d flags 0x%02x\n", $entityId, $in->byte());
					} elseif ($type === 20) {
						echo "Entity $entityId pose {$in->varInt()}\n";
					} elseif ($type === 7) {
						$count = $in->varInt();
						echo "Entity $entityId holds ", $count > 0 ? "item {$in->varInt()} x$count" : 'nothing', "\n";
						break;
					} else {
						break;
					}
				}
				break;
			case JavaProtocol::PLAY_C_SET_EQUIPMENT:
				$entityId = $in->varInt();
				$items = [];
				do {
					$slot = $in->byte();
					$count = $in->varInt();
					$items[] = ($slot & 0x7f) . ':' . ($count > 0 ? "{$in->varInt()}x$count" : 'empty');
					if ($count > 0) {
						$in->varInt();
						$in->varInt();
					}
				} while (($slot & 0x80) !== 0);
				echo "Entity $entityId equipment ", implode(' ', $items), "\n";
				break;
			case JavaProtocol::PLAY_C_BOSS_EVENT:
				$in->uuid();
				$action = $in->varInt();
				echo "Boss bar action $action", match ($action) {
					0 => ': ' . $in->nbt() . sprintf(' health %.2f', $in->float()),
					2 => sprintf(' health %.2f', $in->float()),
					default => '',
				}, "\n";
				break;
			case JavaProtocol::PLAY_C_SET_OBJECTIVE:
				echo "Objective {$in->string()} mode {$in->byte()}\n";
				break;
			case JavaProtocol::PLAY_C_SET_DISPLAY_OBJECTIVE:
				echo "Display slot {$in->varInt()}: {$in->string()}\n";
				break;
			case JavaProtocol::PLAY_C_SET_SCORE:
				$owner = $in->string();
				$objective = $in->string();
				$score = $in->varInt();
				echo "Score $owner in $objective = $score", $in->bool() ? ' as ' . $in->nbt() : '', "\n";
				break;
			case JavaProtocol::PLAY_C_SOUND:
				$holder = $in->varInt();
				$sound = $holder === 0 ? $in->string() : 'registry ' . ($holder - 1);
				if ($holder === 0 && $in->bool()) {
					$in->float();
				}
				echo "Sound $sound source {$in->varInt()}", sprintf(' at %.1f %.1f %.1f', $in->int() / 8, $in->int() / 8, $in->int() / 8), sprintf(' volume %.2f pitch %.2f', $in->float(), $in->float()), "\n";
				break;
			case JavaProtocol::PLAY_C_LEVEL_EVENT:
				$event = $in->int();
				[$x, $y, $z] = $in->position();
				echo "Level event $event at $x $y $z data {$in->int()}\n";
				break;
			case JavaProtocol::PLAY_C_LEVEL_PARTICLES:
				$in->bool();
				$in->bool();
				$x = $in->double();
				$y = $in->double();
				$z = $in->double();
				$in->get(16);
				echo sprintf('Particles at %.1f %.1f %.1f', $x, $y, $z), " count {$in->int()} type {$in->varInt()}\n";
				break;
			case JavaProtocol::PLAY_C_GAME_EVENT:
				echo "Game event {$in->byte()} value {$in->float()}\n";
				break;
			case JavaProtocol::PLAY_C_STOP_SOUND:
				echo "Stop sound flags {$in->byte()}\n";
				break;
			case JavaProtocol::PLAY_C_SHOW_DIALOG:
				echo "Dialog {$in->varInt()}: {$in->nbt()}\n";
				break;
			case JavaProtocol::PLAY_C_CLEAR_DIALOG:
				echo "Dialog cleared\n";
				break;
			case JavaProtocol::PLAY_C_TAKE_ITEM_ENTITY:
				echo "Entity {$in->varInt()} picked up by {$in->varInt()}\n";
				break;
			case JavaProtocol::PLAY_C_RESPAWN:
				echo "Respawned in dimension type ", $in->varInt(), " ", $in->string(), "\n";
				break;
			case JavaProtocol::PLAY_C_LEVEL_CHUNK_WITH_LIGHT:
				$counts['chunks'] = ($counts['chunks'] ?? 0) + 1;
				$counts['non-air blocks'] = ($counts['non-air blocks'] ?? 0) + readChunk($in);
				break;
		}
	}

	if (!$actionsDone && $state === 'play' && $position !== null && ($counts['chunks'] ?? 0) > 0) {
		$actionsDone = true;
		$send(new PacketWriter(JavaProtocol::PLAY_S_PLAYER_LOADED));
	}
	if ($actionsDone) {
		while ($actions !== [] && microtime(true) >= $resumeAt) {
			$action = array_shift($actions);
			[$verb, $arg] = array_pad(explode(':', $action, 2), 2, '');
			switch ($verb) {
				case 'chat':
					$send((new PacketWriter(JavaProtocol::PLAY_S_CHAT))->string($arg)->long((int) (microtime(true) * 1000))->long(0)->bool(false)->varInt(0)->put("\x00\x00\x00")->byte(0));
					break;
				case 'command':
					$send((new PacketWriter(JavaProtocol::PLAY_S_CHAT_COMMAND))->string($arg));
					break;
				case 'hold':
					$send((new PacketWriter(JavaProtocol::PLAY_S_SET_CARRIED_ITEM))->short((int) $arg));
					break;
				case 'break':
				case 'place':
					[$x, $y, $z] = array_map('intval', explode(' ', $arg));
					$send($verb === 'break'
						? (new PacketWriter(JavaProtocol::PLAY_S_PLAYER_ACTION))->varInt(0)->position($x, $y, $z)->byte(1)->varInt(++$sequence)
						: (new PacketWriter(JavaProtocol::PLAY_S_USE_ITEM_ON))->varInt(0)->position($x, $y, $z)->varInt(1)->float(0.5)->float(1)->float(0.5)->bool(false)->bool(false)->varInt(++$sequence));
					break;
				case 'click':
					[$window, $slot, $button, $mode] = array_map('intval', array_pad(explode(' ', $arg), 4, '0'));
					$send((new PacketWriter(JavaProtocol::PLAY_S_CONTAINER_CLICK))->varInt($window)->varInt(0)->short($slot)->byte($button)->varInt($mode)->varInt(0)->bool(false));
					break;
				case 'creative':
					[$slot, $item, $count] = array_map('intval', array_pad(explode(' ', $arg), 3, '0'));
					$packet = (new PacketWriter(JavaProtocol::PLAY_S_SET_CREATIVE_MODE_SLOT))->short($slot)->varInt($count);
					$send($count > 0 ? $packet->varInt($item)->varInt(0)->varInt(0) : $packet);
					break;
				case 'input':
					$send((new PacketWriter(JavaProtocol::PLAY_S_PLAYER_INPUT))->byte((int) $arg));
					break;
				case 'close':
					$send((new PacketWriter(JavaProtocol::PLAY_S_CONTAINER_CLOSE))->varInt((int) $arg));
					break;
				case 'wait':
					$resumeAt = microtime(true) + (float) $arg;
					break;
				case 'form':
					// form:id key=i1 key=b0 key=f2.5 key=sText
					$parts = explode(' ', $arg);
					$payload = \pocketmine\nbt\tag\CompoundTag::create();
					foreach (array_slice($parts, 1) as $pair) {
						[$key, $value] = explode('=', $pair, 2);
						$raw = substr($value, 1);
						match ($value[0]) {
							'i' => $payload->setInt($key, (int) $raw),
							'b' => $payload->setByte($key, (int) $raw),
							'f' => $payload->setFloat($key, (float) $raw),
							default => $payload->setString($key, $raw),
						};
					}
					$nbt = (new PacketWriter(0))->nbt($payload)->getData();
					$send((new PacketWriter(JavaProtocol::PLAY_S_CUSTOM_CLICK_ACTION))->string($parts[0])->byteArray(substr($nbt, 1)));
					break;
				case 'walk':
					for ($i = 1; $i <= 20; ++$i) {
						$send((new PacketWriter(JavaProtocol::PLAY_S_MOVE_PLAYER_POS))->double($position[0] + $i * 0.2)->double($position[1])->double($position[2])->byte(1));
						usleep(50000);
					}
					break;
			}
		}
	}
}

ksort($counts);
echo "Received:\n";
foreach ($counts as $key => $count) {
	echo "  $key x$count\n";
}
