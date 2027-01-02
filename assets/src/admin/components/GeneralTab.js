import {
	Card,
	CardBody,
	CardHeader,
	ToggleControl,
	TextControl,
	__experimentalVStack as VStack,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { useGeo, countryName } from './geo';
import ConsentModeCard from './ConsentModeCard';

// Mirrors Settings::GTM_PATTERN on the server.
const GTM_ID_PATTERN = /^GTM-[A-Z0-9]{4,10}$/;

const admin = window.consentaroAdmin || {};

const GeoStatus = ( { geo, geoEnabled } ) => {
	if ( ! geo ) {
		return null;
	}

	let tone = 'neutral';
	let message;

	if ( ! geoEnabled ) {
		message = __(
			'Location targeting is off — the banner is shown to every visitor.',
			'consentaro'
		);
	} else if ( ! geo.detected ) {
		tone = 'warn';
		message = __(
			'Your location: couldn’t detect it (common on a local site) — the banner is shown anyway, to be safe.',
			'consentaro'
		);
	} else if ( geo.is_eu ) {
		tone = 'eu';
		message = sprintf(
			/* translators: %s: country code, e.g. DE */
			__(
				'Your location: %s (EU/EEA) — visitors from here see the banner.',
				'consentaro'
			),
			countryName( geo.country )
		);
	} else {
		message = sprintf(
			/* translators: %s: country code, e.g. US */
			__(
				'Your location: %s (outside the EU/EEA) — the banner is hidden for visitors from here.',
				'consentaro'
			),
			countryName( geo.country )
		);
	}

	return (
		<div className={ `consentaro-geo consentaro-geo--${ tone }` }>
			<span className="consentaro-geo__text">{ message }</span>
			{ admin.previewUrl && (
				<a
					className="components-button is-secondary consentaro-geo__preview"
					href={ admin.previewUrl }
					target="_blank"
					rel="noopener noreferrer"
				>
					{ __( 'Preview as EU visitor', 'consentaro' ) }
				</a>
			) }
		</div>
	);
};

const GeneralTab = ( { form, onChange } ) => {
	const geo = useGeo();

	const gtmId = form.gtm_id || '';
	const gtmState =
		gtmId === '' ? 'empty' : GTM_ID_PATTERN.test( gtmId ) ? 'valid' : 'invalid';

	return (
		<VStack spacing={ 4 }>
			<Card className="consentaro-admin__card">
				<CardHeader>
					<strong>{ __( 'General', 'consentaro' ) }</strong>
					<span className="consentaro-admin__card-sub">
						{ __( 'On or off, Tag Manager, and who sees the banner', 'consentaro' ) }
					</span>
				</CardHeader>
				<CardBody>
					<VStack spacing={ 5 }>
						<ToggleControl
							label={ __( 'Enable Consentaro', 'consentaro' ) }
							checked={ !! form.enabled }
							onChange={ ( enabled ) => onChange( 'enabled', enabled ) }
							__nextHasNoMarginBottom
						/>

						<div className="consentaro-admin__field consentaro-admin__field--narrow">
							<TextControl
								label={ __( 'GTM Container ID', 'consentaro' ) }
								help={
									gtmState === 'invalid' ? (
										<span
											className="consentaro-admin__field-error"
											role="alert"
										>
											{ __(
												'That doesn’t look like a GTM ID. Use the form GTM-XXXXXXX (letters and numbers, 4–10 after “GTM-”). It won’t be saved until fixed.',
												'consentaro'
											) }
										</span>
									) : gtmState === 'valid' ? (
										<span className="consentaro-admin__field-ok">
											<span aria-hidden="true">✓ </span>
											{ __( 'Looks valid', 'consentaro' ) }
										</span>
									) : (
										__( 'Example: GTM-XXXXXXX', 'consentaro' )
									)
								}
								placeholder="GTM-"
								value={ gtmId }
								onChange={ ( value ) =>
									onChange(
										'gtm_id',
										value.toUpperCase().replace( /\s+/g, '' )
									)
								}
								__nextHasNoMarginBottom
								__next40pxDefaultSize
							/>
						</div>

						<div className="consentaro-admin__section">
							<ToggleControl
								label={ __( 'Show the banner only in Europe, the UK and Switzerland', 'consentaro' ) }
								help={ __(
									'When off, every visitor sees it. Other countries have consent rules too, so choose what fits your visitors.',
									'consentaro'
								) }
								checked={ !! form.geo_enabled }
								onChange={ ( geo_enabled ) =>
									onChange( 'geo_enabled', geo_enabled )
								}
								__nextHasNoMarginBottom
							/>
							{ !! form.geo_enabled && (
								<div className="consentaro-admin__field consentaro-admin__field--indent">
									<ToggleControl
										label={ __(
											'This site is behind Cloudflare',
											'consentaro'
										) }
										help={ __(
											'Only enable this if your site actually proxies traffic through Cloudflare (orange-cloud DNS). Cloudflare-supplied headers are used for faster, more accurate country detection — but if your site is not really behind Cloudflare, these headers can be faked by anyone, letting them force the wrong country and skip the consent banner. Leave off if unsure.',
											'consentaro'
										) }
										checked={ !! form.cf_trusted }
										onChange={ ( cf_trusted ) =>
											onChange( 'cf_trusted', cf_trusted )
										}
										__nextHasNoMarginBottom
									/>
								</div>
							) }
							<GeoStatus geo={ geo } geoEnabled={ !! form.geo_enabled } />
						</div>
					</VStack>
				</CardBody>
			</Card>

			<ConsentModeCard form={ form } onChange={ onChange } />
		</VStack>
	);
};

export default GeneralTab;
