import { __ } from '@wordpress/i18n';

const Mark = () => (
	<svg width="34" height="34" viewBox="0 0 36 36" aria-hidden="true">
		<rect width="36" height="36" rx="8" fill="#0E7C66" />
		<path
			d="M10 18.5 L15.5 24 L26 12.5"
			fill="none"
			stroke="#fff"
			strokeWidth="3"
			strokeLinecap="round"
			strokeLinejoin="round"
		/>
		<circle cx="29" cy="7" r="3.5" fill="#F5B942" />
	</svg>
);

const PAGES = [
	[ 'home', __( 'Home', 'consentaro' ) ],
	[ 'services', __( 'Services', 'consentaro' ) ],
	[ 'banner', __( 'Banner', 'consentaro' ) ],
	[ 'records', __( 'Records', 'consentaro' ) ],
	[ 'settings', __( 'Settings', 'consentaro' ) ],
	[ 'help', __( 'Help', 'consentaro' ) ],
];

export const PAGE_IDS = PAGES.map( ( [ id ] ) => id );

const Header = ( { enabled, page, welcome, onSkip } ) => (
	<header className="consentaro-head">
		<div className="consentaro-head__top">
			<div className="consentaro-head__brand">
				<Mark />
				<strong>Consentaro</strong>
			</div>
			{ welcome ? (
				<button type="button" className="consentaro-link" onClick={ onSkip }>
					{ __( 'Skip, I will set it up myself', 'consentaro' ) }
				</button>
			) : (
				<span className={ `consentaro-head__state ${ enabled ? '' : 'is-off' }` }>
					<span aria-hidden="true" />
					{ enabled
						? __( 'Banner is live', 'consentaro' )
						: __( 'Banner is off', 'consentaro' ) }
				</span>
			) }
		</div>
		{ ! welcome && (
			<nav className="consentaro-head__nav" aria-label={ __( 'Consentaro', 'consentaro' ) }>
				{ PAGES.map( ( [ id, label ] ) => (
					<a
						key={ id }
						href={ `#${ id }` }
						aria-current={ page === id ? 'page' : undefined }
					>
						{ label }
					</a>
				) ) }
			</nav>
		) }
	</header>
);

export default Header;
