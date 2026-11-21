import {
	Card,
	CardBody,
	CardHeader,
	ToggleControl,
	RadioControl,
	Button,
	__experimentalNumberControl as NumberControl,
	__experimentalVStack as VStack,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';

const STATUS = {
	ok: { icon: '✓', label: __( 'OK', 'consentaro' ) },
	warn: { icon: '!', label: __( 'Warning', 'consentaro' ) },
	error: { icon: '✕', label: __( 'Error', 'consentaro' ) },
	info: { icon: 'i', label: __( 'Info', 'consentaro' ) },
};

const clampWait = ( value ) => {
	const n = parseInt( value, 10 );
	if ( Number.isNaN( n ) ) {
		return 500;
	}
	return Math.max( 0, Math.min( 2000, n ) );
};

const ConsentModeCard = ( { form, onChange } ) => {
	const [ checking, setChecking ] = useState( false );
	const [ result, setResult ] = useState( null );
	const [ failed, setFailed ] = useState( false );

	const geoOn = !! form.geo_enabled;
	const mode = form.consent_default_mode === 'regional' ? 'regional' : 'denied_everywhere';

	const runCheck = async () => {
		setChecking( true );
		setFailed( false );
		try {
			setResult( await apiFetch( { path: '/consentaro/v1/consent-mode/check' } ) );
		} catch ( e ) {
			setResult( null );
			setFailed( true );
		}
		setChecking( false );
	};

	const counts = ( result?.checks || [] ).reduce( ( acc, c ) => {
		acc[ c.status ] = ( acc[ c.status ] || 0 ) + 1;
		return acc;
	}, {} );

	let announcement = '';
	if ( checking ) {
		announcement = __( 'Running Consent Mode check…', 'consentaro' );
	} else if ( failed ) {
		announcement = __( 'The Consent Mode check could not run.', 'consentaro' );
	} else if ( result ) {
		announcement = sprintf(
			/* translators: 1: errors, 2: warnings */
			__( 'Consent Mode check finished: %1$d errors, %2$d warnings.', 'consentaro' ),
			counts.error || 0,
			counts.warn || 0
		);
	}

	return (
		<Card className="consentaro-admin__card">
			<CardHeader>
				<strong>{ __( 'Consent Mode', 'consentaro' ) }</strong>
				<span className="consentaro-admin__card-sub">
					{ __( 'Google Consent Mode v2 behaviour', 'consentaro' ) }
				</span>
			</CardHeader>
			<CardBody>
				<VStack spacing={ 5 }>
					<div className="consentaro-admin__section">
						<RadioControl
							label={ __( 'Default behaviour', 'consentaro' ) }
							selected={ mode }
							options={ [
								{
									label: __(
										'Deny everywhere (recommended, safest)',
										'consentaro'
									),
									value: 'denied_everywhere',
								},
								{
									label: __(
										'Deny only in EU/EEA/UK/CH, allow elsewhere',
										'consentaro'
									),
									value: 'regional',
									disabled: ! geoOn,
								},
							] }
							onChange={ ( value ) => {
								if ( value === 'regional' && ! geoOn ) {
									return;
								}
								onChange( 'consent_default_mode', value );
							} }
						/>
						{ ! geoOn && (
							<p className="consentaro-admin__note" role="note">
								{ __(
									'Unavailable while the geo-based banner is off: without location detection the banner is shown to everyone, so tracking has to stay denied everywhere. Turn on the geo-based banner above to use this option.',
									'consentaro'
								) }
							</p>
						) }
						{ mode === 'regional' && (
							<p className="consentaro-admin__note consentaro-admin__note--warn" role="note">
								{ __(
									'This is a legal decision. Some US states (for example California) and other regions also have consent rules, so allowing tracking outside the EU may not be lawful for your visitors. Ask a qualified professional about the laws that apply to you. If your location can’t be detected, Consentaro falls back to denied.',
									'consentaro'
								) }
							</p>
						) }
					</div>

					<ToggleControl
						label={ __( 'URL passthrough (url_passthrough)', 'consentaro' ) }
						help={ __(
							'Keeps ad-click information in page URLs while ad storage is denied, so Google Ads and Analytics can still measure conversions without cookies. Off by default because it adds identifiers to links.',
							'consentaro'
						) }
						checked={ !! form.url_passthrough }
						onChange={ ( v ) => onChange( 'url_passthrough', v ) }
						__nextHasNoMarginBottom
					/>

					<ToggleControl
						label={ __( 'Ads data redaction (ads_data_redaction)', 'consentaro' ) }
						help={ __(
							'While ad storage is denied, removes ad-click identifiers from requests sent to Google. Off by default because it can reduce ad measurement.',
							'consentaro'
						) }
						checked={ !! form.ads_data_redaction }
						onChange={ ( v ) => onChange( 'ads_data_redaction', v ) }
						__nextHasNoMarginBottom
					/>

					<div className="consentaro-admin__section">
						<strong className="consentaro-admin__section-heading">
							{ __( 'Advanced', 'consentaro' ) }
						</strong>
						<div className="consentaro-admin__field consentaro-admin__field--narrow">
							<NumberControl
								label={ __( 'Wait for update (ms)', 'consentaro' ) }
								help={ __(
									'How long Google tags wait for a consent choice before using the default (0–2000).',
									'consentaro'
								) }
								value={ form.wait_for_update_ms ?? 500 }
								min={ 0 }
								max={ 2000 }
								step={ 50 }
								onChange={ ( v ) => onChange( 'wait_for_update_ms', clampWait( v ) ) }
								__next40pxDefaultSize
							/>
						</div>
					</div>

					<div className="consentaro-admin__section">
						<div>
							<Button
								variant="secondary"
								onClick={ runCheck }
								isBusy={ checking }
								disabled={ checking }
								__next40pxDefaultSize
							>
								{ __( 'Run check', 'consentaro' ) }
							</Button>
						</div>
						<p className="consentaro-admin__note">
							{ __(
								'Checks the last saved settings by loading your home page from your own server. Save changes first.',
								'consentaro'
							) }
						</p>
						<div className="consentaro-sr-live" aria-live="polite" role="status">
							{ announcement }
						</div>
						{ result?.state === 'unknown' && (
							<p className="consentaro-admin__note consentaro-admin__note--warn">
								{ __( 'Result: unknown', 'consentaro' ) }
							</p>
						) }
						{ failed && (
							<p className="consentaro-admin__field-error">
								{ __( 'The check could not run. Please try again.', 'consentaro' ) }
							</p>
						) }
						{ result && (
							<ul className="consentaro-check">
								{ result.checks.map( ( c ) => {
									const s = STATUS[ c.status ] || STATUS.info;
									return (
										<li
											key={ c.id }
											className={ `consentaro-check__item consentaro-check__item--${ c.status }` }
										>
											<span className="consentaro-check__badge">
												<span aria-hidden="true">{ s.icon }</span>{ ' ' }
												{ s.label }
											</span>
											<span className="consentaro-check__msg">{ c.message }</span>
										</li>
									);
								} ) }
							</ul>
						) }
					</div>
				</VStack>
			</CardBody>
		</Card>
	);
};

export default ConsentModeCard;
