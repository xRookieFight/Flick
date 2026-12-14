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

use aquarelay\network\SocketWaker;
use aquarelay\ProxyServer;
use flick\java\JavaEdition;
use flick\java\session\JavaSession;
use pmmp\thread\Thread;
use pocketmine\snooze\SleeperHandlerEntry;
use function explode;
use function pack;

/**
 * Main thread side of the network thread: turns its events into session calls and session output into commands.
 */
final class JavaNetworkInterface
{
	private const EVENTS_PER_WAKEUP = 1024;

	private JavaNetworkThread $thread;
	private SleeperHandlerEntry $sleeperEntry;
	/** @var array<int, JavaSession> */
	private array $sessions = [];

	public function __construct(
		private readonly JavaEdition $edition,
		private readonly ProxyServer $server,
		string $address,
		int $port
	) {
		$this->sleeperEntry = $server->getTickSleeper()->addNotifier($this->processEvents(...));
		$this->thread = new JavaNetworkThread(
			$server->getLogger(),
			$this->sleeperEntry,
			new SocketWaker(),
			\aquarelay\PATH . 'vendor/autoload.php',
			$edition->getFlick()->getSourcePath(),
			$address,
			$port
		);
	}

	/**
	 * @throws \RuntimeException if the port can't be used
	 */
	public function start() : void
	{
		$this->thread->start(Thread::INHERIT_NONE);
		$this->thread->synchronized(function () : void {
			while (!$this->thread->hasStarted()) {
				$this->thread->wait();
			}
		});
		$error = $this->thread->getBindError();
		if ($error !== null) {
			$this->thread->join();
			$this->server->getTickSleeper()->removeNotifier($this->sleeperEntry->getNotifierId());
			throw new \RuntimeException($error);
		}
	}

	public function shutdown() : void
	{
		foreach ($this->sessions as $session) {
			$session->disconnect('Proxy is shutting down');
		}
		$this->processEvents();
		$this->thread->command(new ThreadMessage(ThreadMessage::SHUTDOWN, 0));
		$this->thread->join();
		$this->server->getTickSleeper()->removeNotifier($this->sleeperEntry->getNotifierId());
	}

	/**
	 * @return array<int, JavaSession>
	 */
	public function getSessions() : array
	{
		return $this->sessions;
	}

	public function sendPacket(int $connectionId, string $packet) : void
	{
		$this->thread->command(new ThreadMessage(ThreadMessage::SEND, $connectionId, $packet));
	}

	public function setCompression(int $connectionId, int $threshold) : void
	{
		$this->thread->command(new ThreadMessage(ThreadMessage::COMPRESSION, $connectionId, pack('N', $threshold)));
	}

	public function enableEncryption(int $connectionId, string $key) : void
	{
		$this->thread->command(new ThreadMessage(ThreadMessage::ENCRYPTION, $connectionId, $key));
	}

	/**
	 * Closes once everything queued so far was written.
	 */
	public function close(int $connectionId) : void
	{
		$this->thread->command(new ThreadMessage(ThreadMessage::CLOSE, $connectionId));
		unset($this->sessions[$connectionId]);
	}

	private function processEvents() : void
	{
		while (($events = $this->thread->readEvents(self::EVENTS_PER_WAKEUP)) !== []) {
			foreach ($events as $event) {
				$id = $event->connectionId;
				switch ($event->type) {
					case ThreadMessage::OPEN:
						[$ip, $port] = explode(':', $event->data, 2);
						$this->sessions[$id] = new JavaSession($this->edition, $this, $id, $ip, (int) $port);
						break;
					case ThreadMessage::PACKET:
						($this->sessions[$id] ?? null)?->handlePacket($event->data);
						break;
					case ThreadMessage::CLOSED:
						$session = $this->sessions[$id] ?? null;
						unset($this->sessions[$id]);
						$session?->onClose($event->data);
						break;
				}
			}
		}
	}
}
