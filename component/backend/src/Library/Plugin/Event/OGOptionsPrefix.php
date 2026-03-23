<?php
/**
 * @package   socialmagick
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\SocialMagick\Administrator\Library\Plugin\Event;

\defined('_JEXEC') || die;

use Joomla\CMS\Event\AbstractImmutableEvent;
use Joomla\CMS\Event\Result\ResultAware;
use Joomla\CMS\Event\Result\ResultAwareInterface;
use Joomla\CMS\Event\Result\ResultTypeStringAware;
use Joomla\CMS\Menu\MenuItem;
use Joomla\Input\Input;

class OGOptionsPrefix extends AbstractImmutableEvent implements ResultAwareInterface
{
	use ResultAware;
	use ResultTypeStringAware;
	use CheckParamsTrait;

	/**
	 * Concrete event constructor.
	 *
	 * This event takes the following arguments:
	 * * `context` The form context.
	 *
	 * @param   string  $name
	 * @param   array   $arguments
	 * @since   3.0.0
	 */
	public function __construct(string $name = 'onSocialMagickGetOGOptionsPrefix', array $arguments = [])
	{
		$this->checkParams($name, ['context', 'input'], $arguments);

		parent::__construct($name, $arguments);
	}

	/**
	 * Retrieves the `context` argument.
	 *
	 * @return MenuItem|null
	 * @since   3.0.0
	 */
	public function getContext(): ?MenuItem
	{
		return $this->arguments['context'];
	}

	public function getInput(): ?Input
	{
		return $this->arguments['input'];
	}

	/**
	 * Called when setting the `context` argument. Implicitly performs typecheck.
	 *
	 * @param   MenuItem|null  $value  The value we're trying to set.
	 *
	 * @return  MenuItem|null
	 * @since   3.0.0
	 */
	protected function onSetContext(?MenuItem $value): ?MenuItem
	{
		return $value;
	}

	protected function onSetInput(?Input $input): ?Input
	{
		return $input;
	}
}