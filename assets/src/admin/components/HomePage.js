import { Button, Spinner } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, _n, sprintf } from '@wordpress/i18n';
import OutsideNotice from './OutsideNotice';
import { isTrouble } from './serviceState';
import { SERIES, percentSplit, formatDate } from './answers';

const admin = window.consentaroAdmin || {};

const go = ( page ) => () => {
	window.location.hash = page;
};

/* One message at a time: the most important thing first. */
const pickHeadline = ( { settings, status, scanning, onScan, onFix } ) => {
	const failing = status.checks.filter( ( c ) => c.status === 'fix' ).map( ( c ) => c.id );
	const troubled = status.services.filter( isTrouble );

	if ( ! settings.enabled ) {
		return {
			tone: 'ask',
			title: __( 'Your banner is off', 'consentaro' ),
			text: __( 'Visitors are not asked, and nothing waits for their answer.', 'consentaro' ),
			action: __( 'Turn it on', 'consentaro' ),
			onClick: () => onFix( { enabled: true } ),
		};
	}
	if ( ! status.scan ) {
		return {
			title: __( 'Let us look at your site', 'consentaro' ),
			text: __(
				'We open a few of your own pages, like a visitor would, and list what loads there. It takes less than a minute.',
				'consentaro'
			),
			action: scanning ? __( 'Checking…', 'consentaro' ) : __( 'Check my site', 'consentaro' ),
			onClick: onScan,
		};
	}
	if ( status.unknown.length ) {
		return {
			tone: 'ask',
			title: sprintf(
				/* translators: %d: number of services */
				_n(
					'%d service needs your answer',
					'%d services need your answer',
					status.unknown.length,
					'consentaro'
				),
				status.unknown.length
			),
			text: sprintf(
				/* translators: %s: host name, e.g. widget.example.com */
				__( '%s loads before visitors choose, and we do not know what it is for.', 'consentaro' ),
				status.unknown[ 0 ]
			),
			action: __( 'Answer now', 'consentaro' ),
			onClick: go( 'services' ),
		};
	}
	if ( troubled.length ) {
		return {
			tone: 'ask',
			title: sprintf(
				/* translators: %s: service name */
				__( '%s loads before visitors choose', 'consentaro' ),
				troubled[ 0 ].label
			),
			text: __( 'See the Services page for what to do about it.', 'consentaro' ),
			action: __( 'Open Services', 'consentaro' ),
			onClick: go( 'services' ),
		};
	}
	if ( failing.length ) {
		return {
			title: __( 'Almost perfect', 'consentaro' ),
			text: sprintf(
				/* translators: %d: number of items */
				_n(
					'%d thing on the list below can be better.',
					'%d things on the list below can be better.',
					failing.length,
					'consentaro'
				),
				failing.length
			),
		};
	}
	return {
		title: __( 'Everything is in order', 'consentaro' ),
		text: __( 'The trackers we recognise wait until a visitor allows them.', 'consentaro' ),
	};
};

const CHECKS = {
	enabled: {
		title: __( 'The banner is on', 'consentaro' ),
		ok: __( 'Visitors are asked for their choice', 'consentaro' ),
		fix: __( 'Nobody is asked at the moment', 'consentaro' ),
		action: __( 'Turn it on', 'consentaro' ),
		patch: { enabled: true },
	},
	trackers: {
		title: __( 'Trackers wait for permission', 'consentaro' ),
		ok: __( 'Nothing we know loads early', 'consentaro' ),
		fix: __( 'Something loads before visitors choose', 'consentaro' ),
		action: __( 'See which', 'consentaro' ),
		page: 'services',
	},
	signal: {
		title: __( 'Google gets the right signal', 'consentaro' ),
		ok: __( 'All four Consent Mode v2 answers are sent', 'consentaro' ),
		fix: __( 'The Consent Mode signal has a problem', 'consentaro' ),
		action: __( 'Run the full check', 'consentaro' ),
		page: 'settings',
	},
	equal: {
		title: __( 'Rejecting is as easy as accepting', 'consentaro' ),
		ok: __( 'Both buttons look the same', 'consentaro' ),
		fix: __( 'The accept button stands out more', 'consentaro' ),
		action: __( 'Make them equal', 'consentaro' ),
		patch: { banner: { equal_buttons: true } },
	},
	reopen: {
		title: __( 'Visitors can change their mind', 'consentaro' ),
		ok: __( 'A “Cookie settings” button stays on every page', 'consentaro' ),
		fix: __( 'There is no button for it yet', 'consentaro' ),
		action: __( 'Add the button', 'consentaro' ),
		patch: { banner: { reopen_button: true } },
	},
	privacy: {
		title: __( 'Your privacy policy is linked', 'consentaro' ),
		ok: __( 'The banner links to it', 'consentaro' ),
		fix: __( 'The banner has no link to it', 'consentaro' ),
		action: __( 'Choose the page', 'consentaro' ),
		page: 'banner',
	},
};

const CheckIcon = ( { status } ) => (
	<svg width="22" height="22" viewBox="0 0 22 22" aria-hidden="true">
		<circle
			cx="11"
			cy="11"
			r="11"
			fill={ { ok: '#0E7C66', fix: '#F5B942', unknown: '#c7cfcb' }[ status ] }
		/>
		{ status === 'ok' ? (
			<path d="M6 11.5l3.3 3.3L16 8" fill="none" stroke="#fff" strokeWidth="2.2" />
		) : (
			<path d="M11 6v6.4M11 14.6v1.6" fill="none" stroke="#3f2e04" strokeWidth="2.2" />
		) }
	</svg>
);

const Answers = () => {
	const [ data, setData ] = useState( null );
	const [ failed, setFailed ] = useState( false );
	useEffect( () => {
		apiFetch( { path: '/consentaro/v1/insights?range=14' } )
			.then( setData )
			.catch( () => setFailed( true ) );
	}, [] );

	const days = data?.days || [];
	const totals = data?.totals || {};
	const total = SERIES.reduce( ( sum, s ) => sum + ( totals[ s.key ] || 0 ), 0 );
	const max = Math.max(
		1,
		...days.map( ( d ) => SERIES.reduce( ( sum, s ) => sum + d[ s.key ], 0 ) )
	);
	const percents = percentSplit( SERIES.map( ( s ) => totals[ s.key ] || 0 ) );

	let body = <Spinner />;
	if ( failed ) {
		body = <p>{ __( 'Could not load the numbers. Reload the page to try again.', 'consentaro' ) }</p>;
	} else if ( data && total === 0 ) {
		body = (
			<p className="consentaro-empty">
				{ __(
					'No answers yet. This fills in as soon as the first visitor uses the banner.',
					'consentaro'
				) }
			</p>
		);
	} else if ( data ) {
		body = (
			<>
				<div className="consentaro-answers__totals">
					{ SERIES.map( ( s, i ) => (
						<div key={ s.key }>
							<span className="consentaro-answers__name">
								<span style={ { background: s.color } } aria-hidden="true" />
								{ s.label }
							</span>
							<strong>{ percents[ i ] }%</strong>
						</div>
					) ) }
				</div>
				<div
					className="consentaro-answers__bars"
					role="img"
					aria-label={ sprintf(
						/* translators: 1: number of answers, 2: accepted %, 3: rejected %, 4: partly allowed % */
						__(
							'%1$d answers in 14 days: %2$d%% accepted, %3$d%% rejected, %4$d%% chose some',
							'consentaro'
						),
						total,
						...percents
					) }
				>
					{ days.map( ( d ) => (
						<div
							key={ d.date }
							title={ `${ formatDate( d.date ) }: ${ SERIES.map(
								( s ) => `${ s.label } ${ d[ s.key ] }`
							).join( ', ' ) }` }
						>
							{ [ ...SERIES ].reverse().map( ( s ) =>
								d[ s.key ] ? (
									<span
										key={ s.key }
										style={ {
											height: `${ ( d[ s.key ] / max ) * 100 }%`,
											background: s.color,
										} }
									/>
								) : null
							) }
						</div>
					) ) }
				</div>
				<div className="consentaro-answers__axis">
					<span>{ formatDate( days[ 0 ].date ) }</span>
					<span>
						{ sprintf(
							/* translators: %s: number of answers */
							_n( '%s answer', '%s answers', total, 'consentaro' ),
							total.toLocaleString()
						) }
					</span>
					<span>{ formatDate( days[ days.length - 1 ].date ) }</span>
				</div>
			</>
		);
	}

	return (
		<section className="consentaro-panel consentaro-answers">
			<h2>{ __( 'How visitors answered, last 14 days', 'consentaro' ) }</h2>
			{ body }
		</section>
	);
};

const HomePage = ( { settings, status, scanning, scanError, onScan, onFix } ) => {
	if ( ! status ) {
		return <Spinner />;
	}
	const headline = pickHeadline( { settings, status, scanning, onScan, onFix } );

	return (
		<>
			<section className={ `consentaro-hero ${ headline.tone === 'ask' ? 'is-ask' : '' }` }>
				<div>
					<h1>{ headline.title }</h1>
					<p>{ headline.text }</p>
				</div>
				{ headline.action && (
					<Button onClick={ headline.onClick } disabled={ scanning }>
						{ headline.action }
					</Button>
				) }
			</section>

			<OutsideNotice geoEnabled={ !! settings.enabled && !! settings.geo_enabled } />

			<div className="consentaro-cols">
				<div className="consentaro-cols__main">
					<Answers />
				</div>
				<section className="consentaro-cols__side consentaro-checks">
					<h2>
						{ status.scan
							? sprintf(
									/* translators: %s: date */
									__( 'Checked %s', 'consentaro' ),
									new Date( status.scan.time * 1000 ).toLocaleDateString( undefined, {
										day: 'numeric',
										month: 'long',
									} )
							  )
							: __( 'Not checked yet', 'consentaro' ) }
					</h2>
					<ul>
						{ status.checks.map( ( { id, status: state } ) => {
							const check = CHECKS[ id ];
							return (
								<li key={ id }>
									<CheckIcon status={ state } />
									<span>
										<strong>{ check.title }</strong>
										<span>
											{ state === 'unknown'
												? __( 'Check your site to find out', 'consentaro' )
												: check[ state ] }
										</span>
										{ state === 'fix' && (
											<button
												type="button"
												className="consentaro-link"
												onClick={
													check.patch
														? () => onFix( check.patch )
														: go( check.page )
												}
											>
												{ check.action }
											</button>
										) }
									</span>
								</li>
							);
						} ) }
					</ul>
					{ scanError && (
						<p className="consentaro-hint" role="alert">
							{ scanError }
						</p>
					) }
					<Button variant="secondary" onClick={ onScan } disabled={ scanning } isBusy={ scanning }>
						{ scanning
							? __( 'Checking…', 'consentaro' )
							: __( 'Check again', 'consentaro' ) }
					</Button>
				</section>
			</div>

			{ admin.proUrl && ! settings.pro_card_hidden && (
				<section className="consentaro-pro">
					<div>
						<h2>{ __( 'Want a weekly watch on this?', 'consentaro' ) }</h2>
						<p>
							{ __(
								'Consentaro Pro rescans every week, emails you when a new tracker appears, and keeps your cookie list up to date.',
								'consentaro'
							) }
						</p>
					</div>
					<div>
						<a href={ admin.proUrl } target="_blank" rel="noopener noreferrer">
							{ __( 'See what Pro adds', 'consentaro' ) }
						</a>
						<button
							type="button"
							className="consentaro-link"
							onClick={ () => onFix( { pro_card_hidden: true } ) }
						>
							{ __( 'Hide', 'consentaro' ) }
						</button>
					</div>
				</section>
			) }
		</>
	);
};

export default HomePage;
