<?php

declare(strict_types=1);

namespace Acme\BrokenBundle\Service;

class OwnFunctions
{
    public function run(): void
    {
        $this->log('Same name as a method that is gone from Contao, but defined here');
    }

    public function dump(string $value): string
    {
        return $value;
    }

    private function log(string $message): void
    {
    }
}
