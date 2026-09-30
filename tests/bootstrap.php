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

/**
 * The image adapters resolve fonts (and only fonts) under the site's public root. Point the
 * constants at a throwaway root populated with a copy of the bundled font, so normalizeFont() can
 * do its job without a Joomla installation.
 */
$unitPublicRoot = sys_get_temp_dir() . '/sm_unit_root';

@mkdir($unitPublicRoot . '/media/com_socialmagick/fonts', 0755, true);

$bundledFont = __DIR__ . '/../component/media/fonts/OpenSans-Bold.ttf';

if (is_file($bundledFont))
{
	@copy($bundledFont, $unitPublicRoot . '/media/com_socialmagick/fonts/OpenSans-Bold.ttf');
}

defined('JPATH_PUBLIC') || define('JPATH_PUBLIC', $unitPublicRoot);
defined('JPATH_ROOT') || define('JPATH_ROOT', $unitPublicRoot);
