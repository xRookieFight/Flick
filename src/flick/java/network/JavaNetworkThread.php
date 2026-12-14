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
use aquarelay\utils\MainLogger;
use flick\java\protocol\PacketDecodeException;
use pmmp\thread\Thread;
use pmmp\thread\ThreadSafeArray;
use pocketmine\snooze\SleeperHandlerEntry;
use function count;
use function gc_disable;
use function in_array;
use function is_file;
use function socket_accept;
use function socket_bind;
use function socket_close;
use function socket_create;
use function socket_getpeername;
use function socket_last_error;
use function socket_listen;
use function socket_read;
use function socket_select;
use function socket_set_nonblock;
use function socket_set_option;
use function socket_strerror;
use function socket_write;
use function spl_autoload_register;
use function str_replace;
use function str_starts_with;
use function strlen;
use function unpack;
use const AF_INET;
use const SO_REUSEADDR;
use const SOCK_STREAM;
use const SOCKET_EAGAIN;
use const SOCKET_EWOULDBLOCK;
use const SOL_SOCKET;
use const SOL_TCP;

/**
 * Accepts Java clients and does all socket work, the main thread only sees whole packets.
 */
final class JavaNetworkThread extends Thread
{
	private const READ_SIZE = 65536;
	private const COMMAND_CHUNK_SIZE = 256;
	/** A client that does not read its packets gets dropped instead of eating memory. */
	private const MAX_PENDING_OUTPUT = 16777216;

	/**
	 * Only used by the thread itself, static properties are not shared.
	 *
	 * @var array<int, JavaConnection>
	 */
	private static array $connections = [];
	private static int $nextId = 1;

	private ThreadSafeArray $commands;
	private ThreadSafeArray $events;
	private bool $running = true;
	private ?string $bindError = null;
	private bool $started = false;

	public function __construct(
		private MainLogger $logger,
		private SleeperHandlerEntry $sleeperEntry,
		private SocketWaker $waker,
		private string $autoloadPath,
		private string $sourcePath,
		private string $address,
		private int $port
	) {
		$this->commands = new ThreadSafeArray();
		$this->events = new ThreadSafeArray();
	}

	public function command(ThreadMessage $message) : void
	{
		$this->commands[] = $message->encode();
		$this->waker->wakeUp();
	}

	/**
	 * @return list<ThreadMessage>
	 */
	public function readEvents(int $limit) : array
	{
		$events = [];
		foreach ($this->events->chunk($limit) as $event) {
			$events[] = ThreadMessage::decode($event);
		}

		return $events;
	}

	public function hasStarted() : bool
	{
		return $this->started;
	}

	public function getBindError() : ?string
	{
		return $this->bindError;
	}

	public function run() : void
	{
		gc_disable();
		require $this->autoloadPath;
		$sourcePath = $this->sourcePath;
		spl_autoload_register(static function (string $class) use ($sourcePath) : void {
			if (str_starts_with($class, 'flick\\')) {
				$file = $sourcePath . '/' . str_replace('\\', '/', $class) . '.php';
				if (is_file($file)) {
					require $file;
				}
			}
		});
		\GlobalLogger::set($this->logger);

		$server = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
		if ($server === false
			|| !socket_set_option($server, SOL_SOCKET, SO_REUSEADDR, 1)
			|| !@socket_bind($server, $this->address, $this->port)
			|| !@socket_listen($server, 128)
		) {
			$this->synchronized(function () : void {
				$this->bindError = socket_strerror(socket_last_error());
				$this->started = true;
				$this->notify();
			});

			return;
		}
		socket_set_nonblock($server);
		$wakeSocket = $this->waker->createSocket();
		$this->synchronized(function () : void {
			$this->started = true;
			$this->notify();
		});

		$notifier = $this->sleeperEntry->createNotifier();
		while ($this->running) {
			$read = [$server, $wakeSocket];
			$write = [];
			foreach (self::$connections as $connection) {
				$read[] = $connection->socket;
				if ($connection->hasOutput()) {
					$write[] = $connection->socket;
				}
			}
			$except = null;
			if (@socket_select($read, $write, $except, 5) === false) {
				continue;
			}

			$this->waker->reset($wakeSocket, in_array($wakeSocket, $read, true));
			$emitted = $this->processCommands();

			foreach ($read as $socket) {
				if ($socket === $wakeSocket) {
					continue;
				}
				if ($socket === $server) {
					$emitted = $this->accept($server) || $emitted;
					continue;
				}
				$connection = $this->findConnection($socket);
				if ($connection !== null) {
					$emitted = $this->readFrom($connection) || $emitted;
				}
			}
			foreach ($write as $socket) {
				$connection = $this->findConnection($socket);
				if ($connection !== null) {
					$emitted = $this->flush($connection) || $emitted;
				}
			}

			if ($emitted) {
				$notifier->wakeupSleeper();
			}
		}

		foreach (self::$connections as $connection) {
			socket_close($connection->socket);
		}
		self::$connections = [];
		socket_close($server);
		socket_close($wakeSocket);
	}

	private function findConnection(\Socket $socket) : ?JavaConnection
	{
		foreach (self::$connections as $connection) {
			if ($connection->socket === $socket) {
				return $connection;
			}
		}

		return null;
	}

	private function accept(\Socket $server) : bool
	{
		$emitted = false;
		while (($socket = @socket_accept($server)) !== false) {
			socket_set_nonblock($socket);
			socket_set_option($socket, SOL_TCP, 1 /* TCP_NODELAY */, 1);
			$id = self::$nextId++;
			self::$connections[$id] = new JavaConnection($socket, $id);
			@socket_getpeername($socket, $ip, $port);
			$this->events[] = (new ThreadMessage(ThreadMessage::OPEN, $id, ($ip ?? '0.0.0.0') . ':' . ($port ?? 0)))->encode();
			$emitted = true;
		}

		return $emitted;
	}

	private function readFrom(JavaConnection $connection) : bool
	{
		$data = @socket_read($connection->socket, self::READ_SIZE);
		if ($data === false) {
			$error = socket_last_error($connection->socket);
			if ($error === SOCKET_EAGAIN || $error === SOCKET_EWOULDBLOCK) {
				return false;
			}
			$this->drop($connection, socket_strerror($error));

			return true;
		}
		if ($data === '') {
			$this->drop($connection, 'Connection closed');

			return true;
		}
		if ($connection->closing) {
			return false;
		}

		try {
			$packets = $connection->receive($data);
		} catch (PacketDecodeException $e) {
			$this->drop($connection, 'Bad frame: ' . $e->getMessage());

			return true;
		}
		foreach ($packets as $packet) {
			$this->events[] = (new ThreadMessage(ThreadMessage::PACKET, $connection->id, $packet))->encode();
		}

		return count($packets) > 0;
	}

	private function flush(JavaConnection $connection) : bool
	{
		$output = $connection->getOutput();
		$written = @socket_write($connection->socket, $output);
		if ($written === false) {
			$error = socket_last_error($connection->socket);
			if ($error === SOCKET_EAGAIN || $error === SOCKET_EWOULDBLOCK) {
				return false;
			}
			$this->drop($connection, socket_strerror($error));

			return true;
		}
		$connection->consumeOutput($written);
		if ($connection->closing && !$connection->hasOutput()) {
			$this->drop($connection, null);
		}

		return false;
	}

	/**
	 * @param string|null $reason null if the main thread asked for it, it knows already
	 */
	private function drop(JavaConnection $connection, ?string $reason) : void
	{
		if (!isset(self::$connections[$connection->id])) {
			return;
		}
		unset(self::$connections[$connection->id]);
		@socket_close($connection->socket);
		if ($reason !== null) {
			$this->events[] = (new ThreadMessage(ThreadMessage::CLOSED, $connection->id, $reason))->encode();
		}
	}

	private function processCommands() : bool
	{
		$emitted = false;
		while (($commands = $this->commands->chunk(self::COMMAND_CHUNK_SIZE)) !== []) {
			foreach ($commands as $raw) {
				$message = ThreadMessage::decode($raw);
				if ($message->type === ThreadMessage::SHUTDOWN) {
					$this->running = false;
					continue;
				}
				$connection = self::$connections[$message->connectionId] ?? null;
				if ($connection === null || $connection->closing) {
					continue;
				}
				switch ($message->type) {
					case ThreadMessage::SEND:
						$connection->queue($message->data);
						if (strlen($connection->getOutput()) > self::MAX_PENDING_OUTPUT) {
							$this->drop($connection, 'Too much pending data');
							$emitted = true;
						}
						break;
					case ThreadMessage::COMPRESSION:
						$connection->setCompressionThreshold(unpack('N', $message->data)[1]);
						break;
					case ThreadMessage::ENCRYPTION:
						$connection->enableEncryption($message->data);
						break;
					case ThreadMessage::CLOSE:
						$connection->closing = true;
						if (!$connection->hasOutput()) {
							$this->drop($connection, null);
						}
						break;
				}
			}
		}

		// writes right away instead of waiting for the next select, most of the time the socket takes it all
		foreach (self::$connections as $connection) {
			if ($connection->hasOutput()) {
				$emitted = $this->flush($connection) || $emitted;
			}
		}

		return $emitted;
	}
}
