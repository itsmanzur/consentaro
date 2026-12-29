import { Button, Spinner } from '@wordpress/components';
import { useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import SitePreview from './SitePreview';
import PresetPicker from './PresetPicker';
import OutsideNotice from './OutsideNotice';
import { stateLabel, isTrouble } from './serviceState';

const admin = window.consentaroAdmin || {};

const Row = ( { name, state, tone } ) => (
	<li>
		<span>{ name }</span>
		<span className={ `consentaro-tone--${ tone }` }>{ state }</span>
	</li>
);

const WelcomePage = ( {
	form,
	status,
	scanning,
	scanError,
	saving,
	onScan,
	onChange,
	onChangeBanner,
	onFinish,
} ) => {
	const banner = form.banner;
	const hasPrivacy = !! ( banner.privacy_page_id || banner.privacy_url );

	useEffect( () => {
		if ( ! status?.scan ) {
			onScan();
		}
		// The site's own privacy page is the obvious one to link.
		const own = Number( admin.privacyPageId ) || 0;
		if ( ! hasPrivacy && ( admin.pages || [] ).some( ( p ) => Number( p.id ) === own ) ) {
			onChangeBanner( 'privacy_page_id', own );
		}
	}, [] ); // eslint-disable-line react-hooks/exhaustive-deps

	const services = status?.services || [];
	const unknown = status?.unknown || [];

	return (
		<>
			<h1>{ __( 'Your cookie banner is ready', 'consentaro' ) }</h1>
			<p className="consentaro-lead">
				{ __(
					'It already works, with everything filled in for you. Look it over, pick a style you like, then save.',
					'consentaro'
				) }
			</p>
			<div className="consentaro-cols">
				<div className="consentaro-cols__main">
					<SitePreview banner={ banner } />
					<fieldset className="consentaro-fieldset">
						<legend>{ __( 'Style', 'consentaro' ) }</legend>
						<PresetPicker banner={ banner } onChange={ onChangeBanner } />
					</fieldset>
				</div>
				<div className="consentaro-cols__side">
					<section>
						<h2>{ __( 'What we found', 'consentaro' ) }</h2>
						{ scanning && (
							<p className="consentaro-busy" role="status">
								<Spinner />
								{ __( 'Opening a few of your pages…', 'consentaro' ) }
							</p>
						) }
						{ ! scanning && (
							<ul className="consentaro-found">
								{ services.map( ( s ) => (
									<Row
										key={ s.id }
										name={ s.label }
										state={ stateLabel( s ) }
										tone={ isTrouble( s ) ? 'ask' : 'ok' }
									/>
								) ) }
								{ unknown.map( ( host ) => (
									<Row
										key={ host }
										name={ host }
										state={ __( 'Needs your answer', 'consentaro' ) }
										tone="ask"
									/>
								) ) }
								{ status?.scan && ! services.length && ! unknown.length && (
									<Row
										name={ __( 'Trackers', 'consentaro' ) }
										state={ __( 'None on the pages we opened', 'consentaro' ) }
										tone="ok"
									/>
								) }
								{ scanError && (
									<Row
										name={ __( 'Trackers', 'consentaro' ) }
										state={ __( 'Could not check yet', 'consentaro' ) }
										tone="ask"
									/>
								) }
								<Row
									name={ __( 'Privacy policy page', 'consentaro' ) }
									state={
										hasPrivacy
											? __( 'Linked', 'consentaro' )
											: __( 'Not found', 'consentaro' )
									}
									tone={ hasPrivacy ? 'ok' : 'ask' }
								/>
							</ul>
						) }
						{ ! scanning && unknown.length > 0 && (
							<p className="consentaro-small">
								{ __( 'You can answer after saving, on the next screen.', 'consentaro' ) }
							</p>
						) }
					</section>
					<fieldset className="consentaro-fieldset">
						<legend>{ __( 'Who should see it?', 'consentaro' ) }</legend>
						{ [
							[ false, __( 'Everyone', 'consentaro' ) ],
							[ true, __( 'Only Europe, the UK and Switzerland', 'consentaro' ) ],
						].map( ( [ value, label ] ) => (
							<label key={ label } className="consentaro-radio">
								<input
									type="radio"
									name="consentaro-who"
									checked={ !! form.geo_enabled === value }
									onChange={ () => onChange( 'geo_enabled', value ) }
								/>
								{ label }
							</label>
						) ) }
						<OutsideNotice geoEnabled={ !! form.geo_enabled } />
					</fieldset>
					<Button
						variant="primary"
						className="consentaro-big"
						onClick={ onFinish }
						disabled={ saving }
						isBusy={ saving }
					>
						{ __( 'Save and finish', 'consentaro' ) }
					</Button>
				</div>
			</div>
		</>
	);
};

export default WelcomePage;
