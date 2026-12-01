<?php

use ADT\Utils\TErrorPresenter;
use Nette\Application\Routers\RouteList;
use Tester\Assert;

require __DIR__ . '/../vendor/autoload.php';
Tester\Environment::setup();

class ErrorPresenterRouteListTestList extends RouteList
{
	public function createRoute(string $mask, $metadata = [], int $flags = 0): \Nette\Application\Routers\Route
	{
		return new \Nette\Application\Routers\Route($mask, $metadata);
	}
}

class ErrorPresenterRouteListTestPresenter
{
	use TErrorPresenter {
		findModuleRouteList as public;
	}
}

$portal = new ErrorPresenterRouteListTestList('Portal');
$web = new ErrorPresenterRouteListTestList('Web');
$fancyAdmin = new RouteList();
$fancyAdmin->add($portal);
$root = new ErrorPresenterRouteListTestList();
$root->add($fancyAdmin);
$root->add($web);

// seznam modulu primo v korenu i vnoreny (fancyadmin obaluje sve seznamy do dalsiho RouteList)
Assert::same($web, ErrorPresenterRouteListTestPresenter::findModuleRouteList($root, 'Web:'));
Assert::same($portal, ErrorPresenterRouteListTestPresenter::findModuleRouteList($root, 'Portal:'));
Assert::null(ErrorPresenterRouteListTestPresenter::findModuleRouteList($root, 'Admin:'));

// seznam bez createRoute() nejde pouzit, hleda se dal
$plain = new RouteList('Api');
$root->add($plain);
Assert::null(ErrorPresenterRouteListTestPresenter::findModuleRouteList($root, 'Api:'));
