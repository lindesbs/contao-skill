<?php
if (!defined('TL_ROOT')) die('no');
$GLOBALS['TL_CTE']['texts']['acme_box'] = 'Acme\ContentBox';
array_insert($GLOBALS['FE_MOD'], 2, array('acme' => array('acme_list' => 'Acme\ModuleList')));
$GLOBALS['TL_HOOKS']['replaceInsertTags'][] = array('Acme\Tags', 'replace');
$GLOBALS['TL_MODELS']['tl_acme'] = \Acme\AcmeModel::class;
if (TL_MODE == 'BE') { $GLOBALS['TL_CSS'][] = 'x.css'; }
