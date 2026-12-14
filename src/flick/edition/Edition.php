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

namespace flick\edition;

/**
 * One kind of foreign client Flick lets in, Java Edition for now. An edition owns its listener, its sessions and
 * whatever it needs to turn the Bedrock packets from the proxy into its own protocol. The Bedrock side lives in
 * flick\bedrock and is shared by all of them.
 */
interface Edition
{
	public function getName() : string;

	/**
	 * Starts listening, throws when that fails.
	 */
	public function start() : void;

	public function shutdown() : void;

	/**
	 * Runs every proxy tick.
	 */
	public function tick(float $now) : void;

	public function getPlayerCount() : int;
}
