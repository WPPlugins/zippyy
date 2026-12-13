<?php
/**
 * Exit if accessed directly.
 *
 * @package Zippyy
 * @author Koushik Mondal <koushik@godash.ai>
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Active Function Class
 */
if(!class_exists('Zippyy_Settings')){
    class Zippyy_Settings{
        protected $loader;
        public function __construct() {

        }

        public function run() {
            $this->loader->run();
        }
        public function get_loader() {
            return $this->loader;
        }
    }
}
