<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

defined('_JEXEC') || die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;

/**
 * @var ?string $imageLink
 * @var ?string $title
 * @var ?string $description
 */

/**
 * The og:image value can be set by a template or a third-party extension; it goes into src/href
 * attributes, so only http(s) URLs and relative values are admissible (security.md L8).
 */
$imageLink = (static function (?string $url): ?string
{
	if (empty($url))
	{
		return null;
	}

	$scheme = parse_url($url, PHP_URL_SCHEME);

	if ($scheme !== null && !in_array(strtolower($scheme), ['http', 'https'], true))
	{
		return null;
	}

	return $url;
})($imageLink ?? null);

$e = static fn(?string $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$urlToDisplay = function (?string $url = null) use ($e)
{
	$url ??= Uri::current();
	$uri = Uri::getInstance($url);

	$uriParts = explode('/', $uri->toString(['scheme', 'user', 'pass', 'host', 'port', 'path']));
	$uriParts = array_map($e, $uriParts);
	$urlForDisplay = implode('/<wbr>', $uriParts);

	if ($uri->getQuery())
	{
		$queryParts = $uri->getQuery(true);
		$query = http_build_query($queryParts, '', '&<wbr>');
		$urlForDisplay .= '?<wbr>' . rtrim($query, '=');
	}

	return $urlForDisplay;
};


?>
<div id="plg_system_socialmagic_btn" title="<?= Text::_('PLG_SYSTEM_SOCIALMAGIC_PREVIEW_OPENGRAPH') ?>">
	<span class="fa fas fa-image" aria-hidden="true"></span>
	<span class="plg_system_socialmagic_visually_hidden"><?= Text::_('PLG_SYSTEM_SOCIALMAGIC_PREVIEW_OPENGRAPH') ?></span>
</div>

<div id="plg_system_socialmagic_preview">
	<div id="plg_system_socialmagic_modal_backdrop" class="plg_system_socialmagic_modal_backdrop">
		<div class="plg_system_socialmagic_modal_dialog">
			<div class="plg_system_socialmagic_modal_header">
				<h3 class="plg_system_socialmagic_modal_title">
					<?= Text::_('PLG_SYSTEM_SOCIALMAGIC_OPENGRAPH_PREVIEW') ?>
				</h3>
				<button class="plg_system_socialmagic_modal_close_btn" aria-label="<?= Text::_('JCLOSE') ?>">
					<span aria-hidden="true">&times;</span>
				</button>
			</div>
			<div class="plg_system_socialmagic_modal_body">

				<a class="link-preview" href="<?= $e(Uri::current()) ?>" target="_blank">
					<div class="thumb" aria-hidden="true">
						<?php if (!empty($imageLink)): ?>
						<img src="<?= $e($imageLink) ?>" alt="">
						<?php endif; ?>
					</div>
					<div class="meta">
						<span class="domain"><?= $e(Uri::getInstance()->getHost()) ?></span>
						<h4 class="title"><?= $e($title) ?></h4>
						<?php if (!empty($description)): ?>
						<p class="excerpt"><?= $e($description) ?></p>
						<?php endif; ?>
					</div>
				</a>

				<table class="table table-striped">
					<tbody>
					<tr>
						<th>
							<?= Text::_('PLG_SYSTEM_SOCIALMAGIC_PREVIEW_LBL_IMAGE') ?>
						</th>
						<td>
						<?php if (!empty($imageLink)): ?>
							<a href="<?= $e($imageLink) ?>" target="_blank">
								<?= $urlToDisplay($imageLink) ?>
							</a>
						<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th>
							<?= Text::_('PLG_SYSTEM_SOCIALMAGIC_PREVIEW_LBL_URL') ?>
						</th>
						<td>
							<?= $urlToDisplay() ?>
						</td>
					</tr>
					<tr>
						<th>
							<?= Text::_('PLG_SYSTEM_SOCIALMAGIC_PREVIEW_LBL_TITLE') ?>
						</th>
						<td>
							<?= $e($title) ?>
						</td>
					</tr>
					<tr>
						<th>
							<?= Text::_('PLG_SYSTEM_SOCIALMAGIC_PREVIEW_LBL_DESCRIPTION') ?>
						</th>
						<td>
							<?= $e($description) ?>
						</td>
					</tr>
					</tbody>
				</table>

			</div>
		</div>
	</div>
</div>