<?php
namespace Acme\InsertTag;
/** @internal */
#[AsInsertTag('acme_a')] #[AsInsertTag(name: self::B)]
class T { const B = 'acme_b'; }
