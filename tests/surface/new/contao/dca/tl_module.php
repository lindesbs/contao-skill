<?php

// Loops, references and helper functions, as found in real bundles
$text = static fn (string $sql = "varchar(255) NOT NULL default ''"): array => ['inputType' => 'text', 'sql' => $sql];
$fields = &$GLOBALS['TL_DCA']['tl_module']['fields'];

foreach (['acme_a' => 'text NULL', 'acme_b' => "char(1) NOT NULL default ''"] as $name => $sql) {
    $fields[$name] = $text($sql) + ['search' => true];
}
