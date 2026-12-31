<?php

declare(strict_types=1);

namespace Acme\BrokenBundle\EventListener;

use Contao\CoreBundle\ServiceAnnotation\Hook;

class OldListener
{
    /**
     * @Hook("parseTemplate")
     */
    public function __invoke(): void // COMP-010
    {
    }
}
class SecondClass // PHP-002
{
}
