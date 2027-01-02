import { Spinner } from '@wordpress/components';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

const admin = window.consentaroAdmin || {};
const DEFAULTS = admin.defaults || {};

const SIZES = {
	desktop: { width: 1100, height: 720 },
	mobile: { width: 390, height: 720 },
};

// Same variables Banner::getCustomStyles() prints.
const styleVars = ( banner ) => ( {
	'--consentaro-bg': banner.bg,
	'--consentaro-text': banner.text_color,
	'--consentaro-btn-bg': banner.btn_primary_bg,
	'--consentaro-btn-text': banner.btn_primary_text,
	'--consentaro-btn-secondary-bg': banner.btn_secondary_bg,
	'--consentaro-btn-secondary-text': banner.btn_secondary_text,
	'--consentaro-radius': `${ banner.border_radius }px`,
	'--consentaro-btn-radius': `${ banner.btn_border_radius }px`,
	'--consentaro-btn-direction': banner.btn_layout === 'stacked' ? 'column' : 'row',
	'--consentaro-btn-justify':
		{ center: 'center', right: 'flex-end' }[ banner.btn_align ] || 'flex-start',
	'--consentaro-btn-margin':
		{ center: '0 auto', right: '0 0 0 auto' }[ banner.btn_align ] || '0',
	'--consentaro-font-size': `${ banner.font_size }px`,
} );

// Paint unsaved settings onto the real banner inside the preview page.
const paint = ( doc, banner, view ) => {
	const root = doc.getElementById( 'consentaro-banner' );
	const modal = doc.getElementById( 'consentaro-banner-modal' );
	if ( ! root || ! modal ) {
		return false;
	}

	let reopen = doc.getElementById( 'consentaro-reopen' );
	if ( ! reopen ) {
		reopen = doc.createElement( 'button' );
		reopen.id = 'consentaro-reopen';
		reopen.textContent = __( 'Cookie settings', 'consentaro' );
		doc.body.appendChild( reopen );
	}

	const vars = styleVars( banner );
	[ root, modal, reopen ].forEach( ( el ) =>
		Object.entries( vars ).forEach( ( [ name, value ] ) =>
			el.style.setProperty( name, value )
		)
	);

	const equal = banner.equal_buttons ? ' consentaro-banner--equal' : '';
	root.className = `consentaro-banner consentaro-banner--${ banner.position }${ equal }`;
	root.style.display = view === 'banner' ? '' : 'none';
	modal.className = `consentaro-banner__modal${ equal }${ view === 'modal' ? ' is-open' : '' }`;
	reopen.className = `consentaro-reopen${
		banner.position === 'bottom-right' ? ' consentaro-reopen--right' : ''
	}`;
	reopen.hidden = view !== 'after' || ! banner.reopen_button;

	const title = root.querySelector( '.consentaro-banner__title' );
	if ( title ) {
		title.textContent = banner.title || '';
		title.hidden = ! banner.title;
	}
	const text = root.querySelector( '.consentaro-banner__text' );
	if ( text ) {
		text.textContent = banner.text || DEFAULTS.text || '';
		if ( banner.privacy_page_id || banner.privacy_url ) {
			const link = doc.createElement( 'a' );
			link.className = 'consentaro-banner__link';
			link.href = '#';
			link.textContent = __( 'Privacy Policy', 'consentaro' );
			text.append( ' ', link );
		}
	}
	[
		[ 'accept-all', banner.label_accept || DEFAULTS.label_accept ],
		[ 'deny-all', banner.label_deny || DEFAULTS.label_deny ],
		[ 'customize', banner.label_customize || DEFAULTS.label_customize ],
	].forEach( ( [ action, label ] ) => {
		const button = root.querySelector( `[data-consentaro-action="${ action }"]` );
		if ( button ) {
			button.textContent = label;
		}
	} );

	return true;
};

/**
 * The site's own home page with the banner on it, as a visitor in a banner
 * region sees it. The real front-end markup and CSS are used, so the preview
 * cannot drift from what visitors get.
 */
const SitePreview = ( { banner, view = 'banner', device = 'desktop' } ) => {
	const frame = useRef( null );
	const stage = useRef( null );
	const [ width, setWidth ] = useState( 0 );
	// loading | ready | failed
	const [ state, setState ] = useState( 'loading' );

	const update = useCallback( () => {
		try {
			return paint( frame.current.contentDocument, banner, view );
		} catch ( e ) {
			return false; // Another origin, or the site refuses to be framed.
		}
	}, [ banner, view ] );

	useEffect( () => {
		if ( state === 'ready' ) {
			update();
		}
	}, [ state, update ] );

	useEffect( () => {
		const observer = new window.ResizeObserver( ( entries ) =>
			setWidth( entries[ 0 ].contentRect.width )
		);
		observer.observe( stage.current );
		return () => observer.disconnect();
	}, [] );

	const size = SIZES[ device ];
	const scale = Math.min( 1, width / size.width );

	return (
		<div className="consentaro-preview">
			<div className="consentaro-preview__bar">
				<span>{ __( 'Your site, as a visitor from Europe sees it', 'consentaro' ) }</span>
				<a href={ admin.previewUrl } target="_blank" rel="noopener noreferrer">
					{ __( 'Open full size', 'consentaro' ) }
				</a>
			</div>
			<div
				className="consentaro-preview__stage"
				ref={ stage }
				style={ { height: state === 'failed' ? 'auto' : size.height * scale } }
			>
				{ state === 'loading' && (
					<div className="consentaro-preview__wait">
						<Spinner />
					</div>
				) }
				{ state === 'failed' ? (
					<p className="consentaro-preview__failed">
						{ __(
							'Your site does not allow being shown inside this page. Save your changes and use “Open full size” to see the banner.',
							'consentaro'
						) }
					</p>
				) : (
					<iframe
						ref={ frame }
						title={ __( 'Preview of your site with the banner', 'consentaro' ) }
						src={ admin.previewUrl }
						tabIndex={ -1 }
						onLoad={ () => setState( update() ? 'ready' : 'failed' ) }
						style={ {
							width: size.width,
							height: size.height,
							transform: `translateX(-50%) scale(${ scale })`,
						} }
					/>
				) }
			</div>
		</div>
	);
};

export default SitePreview;
