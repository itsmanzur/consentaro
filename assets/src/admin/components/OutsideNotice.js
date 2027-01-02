import { __, sprintf } from '@wordpress/i18n';
import { useGeo, countryName } from './geo';

const admin = window.consentaroAdmin || {};

/**
 * An owner outside Europe never sees their own banner while it is limited to
 * Europe, and would think the plugin is broken. Say so before they wonder.
 */
const OutsideNotice = ( { geoEnabled } ) => {
	const geo = useGeo();
	if ( ! geoEnabled || ! geo?.detected || geo.is_eu ) {
		return null;
	}

	return (
		<p className="consentaro-hint">
			{ sprintf(
				/* translators: %s: country name */
				__(
					'You are browsing from %s, so you will not see the banner on your own site. Visitors from Europe will.',
					'consentaro'
				),
				countryName( geo.country )
			) }{ ' ' }
			<a href={ admin.previewUrl } target="_blank" rel="noopener noreferrer">
				{ __( 'See it as they do', 'consentaro' ) }
			</a>
		</p>
	);
};

export default OutsideNotice;
