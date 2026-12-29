import { __ } from '@wordpress/i18n';

export const STATE_LABELS = {
	waits: __( 'Waits for consent', 'consentaro' ),
	limited: __( 'No cookies until allowed', 'consentaro' ),
	always: __( 'Always on', 'consentaro' ),
};

export const isTrouble = ( service ) =>
	service.leaked || ( service.state === 'always' && service.category !== 'necessary' );

export const stateLabel = ( service ) =>
	service.leaked || isTrouble( service )
		? __( 'Loads before consent', 'consentaro' )
		: STATE_LABELS[ service.state ];
