import { Button, Spinner } from '@wordpress/components';
import { __, _n, sprintf } from '@wordpress/i18n';
import ScriptsTab from './ScriptsTab';
import { stateLabel, isTrouble } from './serviceState';

const admin = window.consentaroAdmin || {};
const CATEGORIES = admin.categories || {};

const GROUPS = [
	[ 'analytics', __( 'Follow the visitor’s answer about statistics', 'consentaro' ) ],
	[ 'marketing', __( 'Follow the visitor’s answer about marketing', 'consentaro' ) ],
	[ 'personalization', __( 'Follow the visitor’s answer about personal touches', 'consentaro' ) ],
	[ 'necessary', __( 'Work without asking', 'consentaro' ) ],
];

// The site itself: what a normal WordPress visit sets without any tracker.
const isOwnCookie = ( cookie ) => cookie.category === 'necessary';

const ServiceRow = ( { service, onChoose } ) => (
	<li>
		<strong>{ service.label }</strong>
		<span className="consentaro-services__sets">
			{ service.embed && service.state === 'waits' &&
				__( 'Shown as a click-to-load box', 'consentaro' ) }
			{ ! service.embed && service.cookies &&
				sprintf(
					/* translators: %s: cookie names */
					__( 'Known to set %s', 'consentaro' ),
					service.cookies
				) }
		</span>
		<span
			className={ `consentaro-services__state consentaro-tone--${
				isTrouble( service ) ? 'ask' : service.state === 'always' ? 'quiet' : 'ok'
			}` }
		>
			{ stateLabel( service ) }
		</span>
		{ service.embed && admin.embedsInPro ? (
			<span className="consentaro-services__pick">
				{ __( 'Set in Pro → Blocking', 'consentaro' ) }
			</span>
		) : (
			<select
				className="consentaro-services__pick"
				aria-label={ sprintf(
					/* translators: %s: service name */
					__( 'What %s is for', 'consentaro' ),
					service.label
				) }
				value={ service.choice }
				onChange={ ( e ) => onChoose( service.id, e.target.value ) }
			>
				<option value="">{ __( 'Automatic', 'consentaro' ) }</option>
				{ Object.entries( CATEGORIES ).map( ( [ id, label ] ) => (
					<option key={ id } value={ id }>
						{ label }
					</option>
				) ) }
			</select>
		) }
	</li>
);

const ServicesPage = ( { form, settings, status, scanning, scanError, onScan, onFix, onChange } ) => {
	if ( ! status ) {
		return <Spinner />;
	}

	const choose = ( id, category ) => {
		const next = { ...( settings.service_choices || {} ) };
		if ( category ) {
			next[ id ] = category;
		} else {
			delete next[ id ];
		}
		onFix( { service_choices: next } );
	};
	const answer = ( host, category ) =>
		onFix( { script_overrides: { ...( settings.script_overrides || {} ), [ host ]: category } } );

	const leaked = status.services.filter( ( s ) => s.leaked );
	const own = status.cookies.filter( isOwnCookie );
	const others = status.cookies.filter( ( c ) => ! isOwnCookie( c ) );

	return (
		<>
			<div className="consentaro-title">
				<div>
					<h1>{ __( 'Services on your site', 'consentaro' ) }</h1>
					<p className="consentaro-lead">
						{ status.scan
							? sprintf(
									/* translators: 1: number of pages, 2: date and time */
									_n(
										'Found by opening %1$d page, %2$s.',
										'Found by opening %1$d pages, %2$s.',
										status.scan.pages,
										'consentaro'
									),
									status.scan.pages,
									new Date( status.scan.time * 1000 ).toLocaleString( undefined, {
										dateStyle: 'medium',
										timeStyle: 'short',
									} )
							  )
							: __( 'We have not looked at your site yet.', 'consentaro' ) }
					</p>
				</div>
				<Button variant="primary" onClick={ onScan } disabled={ scanning } isBusy={ scanning }>
					{ scanning
						? __( 'Checking…', 'consentaro' )
						: status.scan
						? __( 'Scan again', 'consentaro' )
						: __( 'Scan my site', 'consentaro' ) }
				</Button>
			</div>

			{ scanError && (
				<p className="consentaro-hint" role="alert">
					{ scanError }
				</p>
			) }

			{ settings.script_blocking === false && (
				<section className="consentaro-ask">
					<div>
						<h2>{ __( 'Nothing is held back right now', 'consentaro' ) }</h2>
						<p>
							{ __(
								'Blocking is switched off, so trackers load before visitors choose.',
								'consentaro'
							) }
						</p>
					</div>
					<Button onClick={ () => onFix( { script_blocking: true } ) }>
						{ __( 'Switch blocking on', 'consentaro' ) }
					</Button>
				</section>
			) }

			{ leaked.length > 0 && (
				<section className="consentaro-ask">
					<div>
						<h2>
							{ sprintf(
								/* translators: %s: service names */
								__( 'Still loading early: %s', 'consentaro' ),
								leaked.map( ( s ) => s.label ).join( ', ' )
							) }
						</h2>
						<p>
							{ __(
								'It should wait, but it was on the page already when we looked. A page cache is the usual reason: clear it, then scan again.',
								'consentaro'
							) }
						</p>
					</div>
				</section>
			) }

			{ status.unknown.map( ( host ) => (
				<section className="consentaro-ask" key={ host }>
					<div>
						<h2>
							{ sprintf(
								/* translators: %s: host name */
								__( 'What is %s for on your site?', 'consentaro' ),
								host
							) }
						</h2>
						<p>
							{ __(
								'We do not know this one, so it loads for everyone. If it counts visits or shows ads, it should wait for permission.',
								'consentaro'
							) }
						</p>
					</div>
					<div className="consentaro-ask__answers">
						{ [ 'marketing', 'analytics' ].map( ( id ) => (
							<Button key={ id } onClick={ () => answer( host, id ) }>
								{ sprintf(
									/* translators: %s: category, e.g. Marketing */
									__( '%s, make it wait', 'consentaro' ),
									CATEGORIES[ id ]
								) }
							</Button>
						) ) }
						<Button className="is-quiet" onClick={ () => answer( host, 'necessary' ) }>
							{ __( 'The site needs it', 'consentaro' ) }
						</Button>
					</div>
				</section>
			) ) }

			{ GROUPS.map( ( [ id, note ] ) => {
				const rows = status.services.filter( ( s ) => s.category === id );
				if ( ! rows.length && ! ( id === 'necessary' && status.scan ) ) {
					return null;
				}
				return (
					<section className="consentaro-services" key={ id }>
						<h2>{ CATEGORIES[ id ] }</h2>
						<p className="consentaro-small">{ note }</p>
						<ul>
							{ rows.map( ( s ) => (
								<ServiceRow key={ s.id } service={ s } onChoose={ choose } />
							) ) }
							{ id === 'necessary' && (
								<li>
									<strong>{ __( 'Your own site', 'consentaro' ) }</strong>
									<span className="consentaro-services__sets">
										{ [ 'consentaro_state', ...own.map( ( c ) => c.name ) ]
											.filter( ( n, i, all ) => all.indexOf( n ) === i )
											.join( ', ' ) }
									</span>
									<span className="consentaro-services__state consentaro-tone--quiet">
										{ __( 'Always on', 'consentaro' ) }
									</span>
									<span className="consentaro-services__pick" />
								</li>
							) }
						</ul>
					</section>
				);
			} ) }

			{ others.length > 0 && (
				<section className="consentaro-services">
					<h2>{ __( 'Other cookies your server sets', 'consentaro' ) }</h2>
					<p className="consentaro-small">
						{ __(
							'These come from your theme or plugins, not from a script we can hold back.',
							'consentaro'
						) }
					</p>
					<ul>
						{ others.map( ( c ) => (
							<li key={ c.name }>
								<strong>{ c.name }</strong>
								<span className="consentaro-services__sets">
									{ [ c.provider, c.purpose ].filter( Boolean ).join( ': ' ) ||
										__( 'Not in our list', 'consentaro' ) }
								</span>
								<span className="consentaro-services__state consentaro-tone--quiet">
									{ c.duration }
								</span>
								<span className="consentaro-services__pick" />
							</li>
						) ) }
					</ul>
				</section>
			) }

			{ status.scan && (
				<p className="consentaro-small">
					{ __(
						'A scan reads your pages the way a first-time visitor gets them. What a Google Tag Manager container adds later is not in this list. Google’s own tags in it follow the visitor’s choice; for other tags, set their consent requirements inside Tag Manager.',
						'consentaro'
					) }
				</p>
			) }

			<details className="consentaro-more">
				<summary>{ __( 'Every script seen on real visits', 'consentaro' ) }</summary>
				<ScriptsTab form={ form } onChange={ onChange } />
			</details>
		</>
	);
};

export default ServicesPage;
