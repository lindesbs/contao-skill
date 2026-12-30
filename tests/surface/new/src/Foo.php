<?php
namespace Acme\EventListener;
class Foo { protected $x = [1, 2]; const A = 'a'; private $hidden;
 public function bar(int|null $a, array $b = [], string $new = ""): string|null { foreach ($GLOBALS['TL_HOOKS']['acmeSave'] as $h) { $f = new class { public function no() {} }; } return Foo::class; }
 private function secret() {} }
/** @internal */
class Hidden { public function nope() {} }
