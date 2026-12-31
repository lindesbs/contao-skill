<?php
namespace Acme;
/** @internal */
class Configuration { public function x($node) { $node->children()->scalarNode('old_setting')->end()->booleanNode("kept"); } }
