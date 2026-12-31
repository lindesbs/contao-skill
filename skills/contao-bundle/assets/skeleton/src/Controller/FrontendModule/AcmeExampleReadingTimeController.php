<?php

declare(strict_types=1);

namespace Acme\ExampleBundle\Controller\FrontendModule;

use Acme\ExampleBundle\Repository\ArticleRepository;
use Acme\ExampleBundle\Service\ReadingTime;
use Contao\CoreBundle\Controller\FrontendModule\AbstractFrontendModuleController;
use Contao\CoreBundle\DependencyInjection\Attribute\AsFrontendModule;
use Contao\CoreBundle\Routing\PageFinder;
use Contao\CoreBundle\Twig\FragmentTemplate;
use Contao\ModuleModel;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows how long it takes to read the current page.
 *
 * @internal
 */
#[AsFrontendModule(category: 'miscellaneous')]
class AcmeExampleReadingTimeController extends AbstractFrontendModuleController
{
    public function __construct(
        private readonly ArticleRepository $articleRepository,
        private readonly ReadingTime $readingTime,
        private readonly PageFinder $pageFinder,
    ) {
    }

    protected function getResponse(FragmentTemplate $template, ModuleModel $model, Request $request): Response
    {
        $page = $this->pageFinder->getCurrentPage($request);
        $texts = $page ? $this->articleRepository->findTextsByPage((int) $page->id) : [];
        $minutes = $this->readingTime->getMinutes(implode(' ', $texts));

        if (!$minutes) {
            return new Response();
        }

        $template->set('minutes', $minutes);

        return $template->getResponse();
    }
}
