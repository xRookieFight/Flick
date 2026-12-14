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

namespace flick\java\network;

use function chr;
use function ord;
use function pack;
use function substr;
use function unpack;

/**
 * What goes through the queues between the main thread and the network thread, packed into a string since
 * those queues only take scalars cheaply.
 */
final class ThreadMessage
{
	// network thread to main thread
	public const OPEN = 0;
	public const PACKET = 1;
	public const CLOSED = 2;

	// main thread to network thread
	public const SEND = 10;
	public const COMPRESSION = 11;
	public const ENCRYPTION = 12;
	public const CLOSE = 13;
	public const SHUTDOWN = 14;

	public function __construct(
		public readonly int $type,
		public readonly int $connectionId,
		public readonly string $data = ''
	) {}

	public function encode() : string
	{
		return chr($this->type) . pack('N', $this->connectionId) . $this->data;
	}

	public static function decode(string $message) : self
	{
		return new self(ord($message[0]), unpack('N', substr($message, 1, 4))[1], substr($message, 5));
	}
}
