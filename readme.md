## Installation

```composer require adt/utils```
 
## Dependencies

- ADT\Utils\Guzzle => guzzlehttp/guzzle:^6.3
- ADT\Utils\ResultSet => kdyby/doctrine:^3.2
- ADT\Utils\ErrorPresenter, TErrorPresenter => nette/application:^3.2, adt/routing (RouteList)

## Error page

`ADT\Utils\ErrorPresenter` renders the error page of production (`Debugger::$errorTemplate`, i.e.
`error.phtml` of adt/configurator or `app/error.phtml` of the project), logs 500 to `exception.log`
and 404 of real visitors (bot detection) to `404.log`. The project extends it in the module of its routes
and sets it as the error presenter:

```php
namespace App\UI\Web\Presenters\Error;

class ErrorPresenter extends \ADT\Utils\ErrorPresenter
{
}
```

```neon
application:
	errorPresenter: Web:Error
```
