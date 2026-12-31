<?php

declare(strict_types=1);

namespace Acme\ExampleBundle\EventListener\DataContainer;

use Acme\ExampleBundle\Repository\ItemRepository;
use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\CoreBundle\Slug\Slug;
use Contao\DataContainer;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @internal
 */
#[AsCallback(table: 'tl_acme_example_item', target: 'fields.alias.save')]
class ItemAliasListener
{
    public function __construct(
        private readonly ItemRepository $itemRepository,
        private readonly Slug $slug,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(mixed $value, DataContainer $dc): string
    {
        $id = (int) $dc->id;
        $alias = \is_string($value) ? $value : '';
        $aliasExists = fn (string $alias): bool => $this->itemRepository->aliasExists($alias, $id);

        if ('' === $alias) {
            $title = $dc->getCurrentRecord()['title'] ?? null;

            return $this->slug->generate(\is_string($title) ? $title : '', [], $aliasExists);
        }

        // Contao shows the message of an exception next to the field
        if ($aliasExists($alias)) {
            throw new \RuntimeException($this->translator->trans('ERR.aliasExists', [$alias], 'contao_default'));
        }

        return $alias;
    }
}
