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

use aquarelay\network\PacketSender;

/**
 * The "transport" of a Flick session. Everything the proxy sends to the client ends up in the BedrockClient in the
 * same process, so there is nothing to encrypt and no filter to apply.
 */
final class VirtualPacketSender implements PacketSender
{
	public function __construct(private readonly BedrockClient $client) {}

	public function sendPacket(string $payload, bool $immediate, ?int $receiptId) : void
	{
		$this->client->receiveBatch($payload);
	}

	public function sendRawPacket(string $buffer) : void
	{
		$this->client->receiveBatch($buffer);
	}

	public function enableEncryption(string $key) : void {}

	public function setFilter(string $filter) : void {}

	public function close() : void
	{
		$this->client->onTransportClosed();
	}
}
