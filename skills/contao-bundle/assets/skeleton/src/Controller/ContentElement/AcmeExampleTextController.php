<?php

declare(strict_types=1);

namespace Acme\ExampleBundle\Controller\ContentElement;

use Acme\ExampleBundle\Service\ReadingTime;
use Contao\ContentModel;
use Contao\CoreBundle\Controller\ContentElement\AbstractContentElementController;
use Contao\CoreBundle\DependencyInjection\Attribute\AsContentElement;
use Contao\CoreBundle\Twig\FragmentTemplate;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * @internal
 */
#[AsContentElement(category: 'texts')]
class AcmeExampleTextController extends AbstractContentElementController
{
    public function __construct(private readonly ReadingTime $readingTime)
    {
    }

    protected function getResponse(FragmentTemplate $template, ContentModel $model, Request $request): Response
    {
        $text = (string) $model->text;

        $template->set('text', $text);
        $template->set('minutes', $this->readingTime->getMinutes($text));

        return $template->getResponse();
    }
}
