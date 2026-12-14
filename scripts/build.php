<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$out = $root . '/build/Flick.phar';

if (!is_dir(dirname($out))) {
	mkdir(dirname($out), 0777, true);
}
if (file_exists($out)) {
	unlink($out);
}

$phar = new Phar($out);
$phar->startBuffering();
$phar->addFile($root . '/plugin.yml', 'plugin.yml');
foreach (['src', 'resources'] as $dir) {
	$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $dir, FilesystemIterator::SKIP_DOTS));
	foreach ($iterator as $file) {
		/** @var SplFileInfo $file */
		$phar->addFile($file->getPathname(), $dir . substr($file->getPathname(), strlen($root . '/' . $dir)));
	}
}
$phar->setStub('<?php __HALT_COMPILER();');
// mapping tables are big and compress well, the source barely matters
$phar->compressFiles(Phar::GZ);
$phar->stopBuffering();

echo "Built $out (" . round(filesize($out) / 1024) . " KiB)\n";
