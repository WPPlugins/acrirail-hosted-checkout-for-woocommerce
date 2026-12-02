<?php
/** @package Acrihoch */
defined( 'ABSPATH' ) || exit;
class ACRIHOCH_Cray_Gateway extends ACRIHOCH_Gateway { public function __construct() { parent::__construct( 'cray' ); } }
class ACRIHOCH_Paystack_Gateway extends ACRIHOCH_Gateway { public function __construct() { parent::__construct( 'paystack' ); } }
class ACRIHOCH_Flutterwave_Gateway extends ACRIHOCH_Gateway { public function __construct() { parent::__construct( 'flutterwave' ); } }
class ACRIHOCH_Dodo_Gateway extends ACRIHOCH_Gateway { public function __construct() { parent::__construct( 'dodo' ); } }
