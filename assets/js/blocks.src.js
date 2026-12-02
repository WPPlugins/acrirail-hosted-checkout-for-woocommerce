( function () {
	if ( ! window.wc || ! window.wc.wcSettings || ! window.wc.wcBlocksRegistry ) { return; }
	[ 'cray_payments', 'acrihoch_paystack', 'acrihoch_flutterwave', 'acrihoch_dodo' ].forEach( function ( name ) {
		var settings = window.wc.wcSettings.getSetting( name + '_data', {} );
		var createElement = window.wp && window.wp.element ? window.wp.element.createElement : function ( tag, props, text ) { return text || tag; };
		window.wc.wcBlocksRegistry.registerPaymentMethod( { name: name, label: createElement( 'span', null, settings.title || name ), content: createElement( 'span', null, settings.description || '' ), edit: createElement( 'span', null, settings.description || '' ), canMakePayment: function () { return settings.is_active !== false; }, ariaLabel: settings.title || name, supports: { features: [ 'products' ] } } );
	} );
}() );
