import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';

// Where the person looking at this screen is, according to the plugin.
export const useGeo = () => {
	const [ geo, setGeo ] = useState( null );
	useEffect( () => {
		apiFetch( { path: '/consentaro/v1/geo-check' } )
			.then( setGeo )
			.catch( () => {} );
	}, [] );
	return geo;
};

export const countryName = ( code ) => {
	try {
		return new Intl.DisplayNames( [ document.documentElement.lang || 'en', 'en' ], {
			type: 'region',
		} ).of( code );
	} catch ( e ) {
		return code;
	}
};
