<?php

declare(strict_types=1);

use Contao\CoreBundle\Twig\Defer\DeferTokenParser;
use Contao\CoreBundle\Twig\ResponseContext\AddTokenParser;
use Contao\CoreBundle\Twig\Slots\SlotTokenParser;
use TwigCsFixer\Config\Config;
use TwigCsFixer\File\Finder;
use TwigCsFixer\Rules\File\DirectoryNameRule;
use TwigCsFixer\Rules\File\FileExtensionRule;
use TwigCsFixer\Rules\File\FileNameRule;
use TwigCsFixer\Rules\Literal\CompactHashRule;
use TwigCsFixer\Rules\Node\ForbiddenFunctionRule;
use TwigCsFixer\Rules\Node\ValidConstantFunctionRule;
use TwigCsFixer\Rules\Variable\VariableNameRule;
use TwigCsFixer\Ruleset\Ruleset;
use TwigCsFixer\Standard\TwigCsFixer;

$templates = __DIR__.'/contao/templates';

// Same rules as .twig-cs-fixer.php in contao/contao, without its unpublished HtmlAttributesVariableNameRule
$ruleset = new Ruleset();
$ruleset->addStandard(new TwigCsFixer());
$ruleset->overrideRule(new CompactHashRule(true));
$ruleset->overrideRule(new VariableNameRule(optionalPrefix: '_'));
$ruleset->addRule(new DirectoryNameRule(baseDirectory: $templates));
$ruleset->addRule(new FileNameRule(baseDirectory: $templates, optionalPrefix: '_'));
$ruleset->addRule(new FileExtensionRule());
$ruleset->addRule(new ValidConstantFunctionRule());
$ruleset->addRule(new ForbiddenFunctionRule(['contao_figure', 'insert_tag', 'contao_section', 'contao_sections']));

$config = new Config();
$config->allowNonFixableRules();
$config->addTokenParser(new DeferTokenParser());
$config->addTokenParser(new AddTokenParser(''));
$config->addTokenParser(new SlotTokenParser());
$config->setRuleset($ruleset);
$config->setFinder((new Finder())->in($templates));
$config->setCacheFile(null);

return $config;
