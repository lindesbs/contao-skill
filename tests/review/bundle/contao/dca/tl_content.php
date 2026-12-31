<?php

$GLOBALS['TL_DCA']['tl_content']['palettes']['text'] = str_replace('text;', 'text,acme;', $GLOBALS['TL_DCA']['tl_content']['palettes']['text']);
$GLOBALS['TL_DCA']['tl_content']['palettes']['acme_note'] = '{type_legend},type';
$GLOBALS['TL_DCA']['tl_content']['list']['sorting']['child_record_callback'] = ['tl_acme', 'list'];
