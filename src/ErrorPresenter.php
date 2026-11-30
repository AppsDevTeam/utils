<?php

namespace ADT\Utils;

use Nette\Application\Attributes\Requires;
use Nette\Application\UI\Presenter;
use Tracy\Debugger;

/**
 * Error page of production for application.errorPresenter: Debugger::$errorTemplate (error.phtml of
 * adt/configurator or app/error.phtml of the project). The project extends it in the module of its
 * routes (App\UI\Web\Presenters\Error\ErrorPresenter = Web:Error) - TErrorPresenter looks for the
 * RouteList of the module.
 */
#[Requires(methods: '*')]
abstract class ErrorPresenter extends Presenter
{
	use TErrorPresenter;

	protected function startup(): void
	{
		parent::startup();

		die(require Debugger::$errorTemplate);
	}
}
