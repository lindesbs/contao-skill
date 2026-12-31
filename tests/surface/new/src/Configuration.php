<?php
namespace Acme;
/** @internal */
class Configuration {
    public function x($node, $template) {
        $node->children()->booleanNode('kept');
        $template->set('link', 1);
        $template->title = 'x';
        if ($template->compared == 1) {}
    }
}
