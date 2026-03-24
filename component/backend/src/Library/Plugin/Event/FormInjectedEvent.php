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
use Joomla\CMS\Form\Form;
use Joomla\Registry\Registry;

/**
 * Concrete event class for SocialMagick plugins to inject an OpenGraph form.
 *
 * @since  3.0.0
 */
final class FormInjectedEvent extends AbstractImmutableEvent implements ResultAwareInterface
{
	use ResultAware;
	use ResultTypeStringAware;
	use CheckParamsTrait;

	/**
	 * Concrete event constructor.
	 *
	 * This event takes the following arguments:
	 * * `form` The component item's edit form.
	 *
	 * @param   string  $name
	 * @param   array   $arguments
	 * @since   3.0.0
	 */
	public function __construct(string $name = 'onSocialMagickFormInjected', array $arguments = [])
	{
		$this->checkParams($name, ['form', 'data'], $arguments);

		parent::__construct($name, $arguments);
	}

	/**
	 * Retrieves the `form` argument.
	 *
	 * @return  Form
	 * @since   3.0.0
	 */
	public function getForm(): Form
	{
		return $this->arguments['form'];
	}

	/**
	 * Retrieves the `data` from the arguments array.
	 *
	 * @return  Registry  The data stored in the arguments array.
	 * @since   3.0.2
	 */
	public function getData(): Registry
	{
		return $this->arguments['data'];
	}

	/**
	 * Called when setting the `form` argument. Implicitly performs typecheck.
	 *
	 * @param   Form  $value  The value we're trying to set.
	 *
	 * @return  Form
	 * @since   3.0.0
	 */
	protected function onSetForm(Form $value): Form
	{
		return $value;
	}

	/**
	 * Called when setting the `data` argument.
	 *
	 * Handles the initialization of the Registry object based on the provided data type.
	 *
	 * @param   string|array|object|null  $data  The data to be set.
	 *
	 * @return  Registry  The data normalised as a Joomla Registry object.
	 * @since   3.0.2
	 */
	protected function onSetData(string|array|object|null $data): Registry
	{
		if ($data === null) {
			return new Registry();
		}

		return new Registry($data);
	}
}