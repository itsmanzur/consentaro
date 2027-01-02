import { Card, CardBody, ToggleControl, RangeControl, Button } from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import InsightsTab from './InsightsTab';

const admin = window.consentaroAdmin || {};

const RecordsPage = ( { form, onChange } ) => {
	const exportCsv = async () => {
		try {
			const response = await apiFetch( {
				path: '/consentaro/v1/consent-log/export',
				parse: false,
			} );
			const text = await response.text();
			const blob = new Blob( [ text ], { type: 'text/csv' } );
			const url = window.URL.createObjectURL( blob );
			const link = document.createElement( 'a' );
			link.href = url;
			link.download = 'consentaro-consent-log.csv';
			document.body.appendChild( link );
			link.click();
			document.body.removeChild( link );
			window.URL.revokeObjectURL( url );
		} catch ( e ) {
			// Silent — a failed export isn't worth a blocking error state here.
		}
	};

	return (
		<>
			<h1>{ __( 'Records', 'consentaro' ) }</h1>
			<p className="consentaro-lead">
				{ __( 'What visitors chose, and proof of it if you need any.', 'consentaro' ) }
			</p>
			<InsightsTab />
			<Card className="consentaro-admin__card">
				<CardBody>
		<div className="consentaro-admin__section">
			<ToggleControl
				label={ __(
					'Keep a log of consent decisions',
					'consentaro'
				) }
				help={ __(
					'Off by default. When on, each answer is stored with a timestamp, the categories chosen, and a random non-identifying token — never an IP address, user agent, or other personal identifier. Useful as GDPR “proof of consent.”',
					'consentaro'
				) }
				checked={ !! form.consent_log_enabled }
				onChange={ ( consent_log_enabled ) =>
					onChange( 'consent_log_enabled', consent_log_enabled )
				}
				__nextHasNoMarginBottom
			/>
			{ !! form.consent_log_enabled && (
				<div className="consentaro-admin__field consentaro-admin__field--indent">
					<div className="consentaro-admin__field consentaro-admin__field--narrow">
						<RangeControl
							label={ __(
								'Keep records for (months)',
								'consentaro'
							) }
							value={ form.consent_expiry_months ?? 12 }
							onChange={ ( consent_expiry_months ) =>
								onChange(
									'consent_expiry_months',
									consent_expiry_months
								)
							}
							min={ 1 }
							max={ 24 }
							__nextHasNoMarginBottom
						/>
					</div>
					{ admin.consentLogUrl ? (
						<a
							className="components-button is-secondary"
							href={ admin.consentLogUrl }
						>
							{ __(
								'Open Consent Log (export CSV there) →',
								'consentaro'
							) }
						</a>
					) : (
						<Button
							variant="secondary"
							onClick={ exportCsv }
							__next40pxDefaultSize
						>
							{ __( 'Export CSV', 'consentaro' ) }
						</Button>
					) }
				</div>
			) }
		</div>
				</CardBody>
			</Card>
		</>
	);
};

export default RecordsPage;
