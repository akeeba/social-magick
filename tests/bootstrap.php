<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

/**
 * Define the Joomla security constant so files with `defined('_JEXEC') || die` load correctly.
 */
define('_JEXEC', 1);

require_once __DIR__ . '/../vendor/autoload.php';

/**
 * The tests need the require-dev packages (joomla/registry). `phing git` runs `composer install --no-dev`
 * (the buildfiles default), which removes them — so the first unit run after any build, including the
 * one tests/integration/docker/run.sh does, would otherwise die in dozens of "class not found" errors.
 */
if (!class_exists(\Joomla\Registry\Registry::class))
{
	fwrite(STDERR, "The unit tests need the Composer dev dependencies. Run `composer install` and try again.\n");

	exit(1);
}
