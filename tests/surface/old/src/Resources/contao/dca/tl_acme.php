<?php
use Contao\CoreBundle\DataContainer\PaletteManipulator;
$GLOBALS['TL_DCA']['tl_acme'] = array('palettes' => array('__selector__' => array('x'), 'default' => 'a'), 'fields' => array(
 'id' => array('sql' => "int(10) unsigned NOT NULL auto_increment"),
 'size' => array('inputType' => 'trbl', 'sql' => array('type' => 'string', 'length' => 64)),
 'lang' => array('options' => System::getLanguages(), 'sql' => "varchar(5) NOT NULL default ''")));
PaletteManipulator::create()->addField('a', 'b', PaletteManipulator::POSITION_APPEND)->applyToPalette('default', 'tl_acme');
class tl_acme extends Backend { public function __construct() { parent::__construct(); } public function foo(DataContainer $dc) { return "{$dc->id} ${x}"; } }
