import { Spinner, Button } from '@wordpress/components';
import { useState, useEffect, useCallback, useMemo } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import Header, { PAGE_IDS } from './components/Header';
import Notice from './components/Notice';
import WelcomePage from './components/WelcomePage';
import HomePage from './components/HomePage';
import ServicesPage from './components/ServicesPage';
import RecordsPage from './components/RecordsPage';
import GeneralTab from './components/GeneralTab';
import DesignTab from './components/DesignTab';
import GuideTab from './components/GuideTab';

// Server-derived / transient keys that are never part of the editable form.
const stripTransient = ( data ) => {
	const { rejected, setup, ...rest } = data; // eslint-disable-line no-unused-vars
	return rest;
};

const admin = window.consentaroAdmin || {};

const pageFromHash = () => {
	const id = window.location.hash.replace( '#', '' );
	return PAGE_IDS.includes( id ) ? id : 'home';
};

const App = () => {
	// Last-saved settings (used for the status badge / dirty comparison).
	const [ settings, setSettings ] = useState( null );
	// Working draft the pages edit.
	const [ form, setForm ] = useState( null );
	// Last scan, services found and the checks on Home.
	const [ status, setStatus ] = useState( null );
	const [ scanning, setScanning ] = useState( false );
	const [ scanError, setScanError ] = useState( '' );
	const [ saving, setSaving ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const [ page, setPage ] = useState( pageFromHash );

	useEffect( () => {
		apiFetch( { path: '/consentaro/v1/settings' } )
			.then( ( data ) => {
				const clean = stripTransient( data );
				setSettings( clean );
				setForm( clean );
			} )
			.catch( () => {
				setNotice( {
					status: 'error',
					message: __( 'Failed to load settings.', 'consentaro' ),
				} );
			} );
	}, [] );

	useEffect( () => {
		const onHash = () => {
			setPage( pageFromHash() );
			window.scrollTo( 0, 0 );
		};
		window.addEventListener( 'hashchange', onHash );
		return () => window.removeEventListener( 'hashchange', onHash );
	}, [] );

	const loadStatus = useCallback(
		() =>
			apiFetch( { path: '/consentaro/v1/status' } )
				.then( setStatus )
				.catch( () => {
					setNotice( {
						status: 'error',
						message: __( 'Could not load the state of your site. Reload the page to try again.', 'consentaro' ),
					} );
				} ),
		[]
	);

	// Everything on Home and Services follows from the saved settings.
	useEffect( () => {
		if ( settings ) {
			loadStatus();
		}
	}, [ settings, loadStatus ] );

	const scan = useCallback( async () => {
		setScanning( true );
		setScanError( '' );
		try {
			setStatus( await apiFetch( { path: '/consentaro/v1/scan', method: 'POST' } ) );
		} catch ( e ) {
			setScanError(
				sprintf(
					/* translators: %s: technical reason */
					__(
						'Your server could not open your own pages (%s). Some hosts block that. Your banner is not affected, and services still show up here as visitors browse.',
						'consentaro'
					),
					e?.message || '?'
				)
			);
		} finally {
			setScanning( false );
		}
	}, [] );

	const isDirty = useMemo(
		() => !! settings && !! form && JSON.stringify( settings ) !== JSON.stringify( form ),
		[ settings, form ]
	);

	useEffect( () => {
		if ( ! isDirty ) {
			return;
		}
		const handler = ( e ) => {
			e.preventDefault();
			e.returnValue = '';
			return '';
		};
		window.addEventListener( 'beforeunload', handler );
		return () => window.removeEventListener( 'beforeunload', handler );
	}, [ isDirty ] );

	const updateField = useCallback( ( key, value ) => {
		setForm( ( prev ) => ( { ...prev, [ key ]: value } ) );
	}, [] );

	const updateBanner = useCallback( ( key, value ) => {
		setForm( ( prev ) => ( {
			...prev,
			banner: { ...prev.banner, [ key ]: value },
		} ) );
	}, [] );

	// Reset is about look & feel: words and the privacy link stay.
	const resetBanner = useCallback( () => {
		const { title, ...look } = admin.freshBanner || {}; // eslint-disable-line no-unused-vars
		setForm( ( prev ) => ( { ...prev, banner: { ...prev.banner, ...look } } ) );
	}, [] );

	const discard = useCallback( () => {
		setForm( settings );
		setNotice( null );
	}, [ settings ] );

	const save = useCallback( async ( extra = {} ) => {
		setSaving( true );
		setNotice( null );
		try {
			const response = await apiFetch( {
				path: '/consentaro/v1/settings',
				method: 'POST',
				data: { ...form, ...extra },
			} );
			const { rejected } = response;
			const updated = stripTransient( response );
			setSettings( updated );
			setForm( updated );
			if ( rejected && rejected.length ) {
				setNotice( {
					status: 'warning',
					message:
						__(
							'Settings saved, but this looked invalid and was not changed: ',
							'consentaro'
						) + rejected.join( ', ' ),
				} );
			} else {
				setNotice( {
					status: 'success',
					message: __( 'Settings saved.', 'consentaro' ),
				} );
			}
		} catch ( e ) {
			setNotice( {
				status: 'error',
				message: __( 'Could not save settings.', 'consentaro' ),
			} );
		} finally {
			setSaving( false );
		}
	}, [ form ] );

	// Saves one small change at once WITHOUT touching unsaved edits in the
	// form: only the keys in the patch are merged into both snapshots.
	const saveNow = useCallback( async ( patch ) => {
		try {
			const response = await apiFetch( {
				path: '/consentaro/v1/settings',
				method: 'POST',
				data: patch,
			} );
			const merge = ( prev ) => {
				const next = { ...prev };
				Object.keys( patch ).forEach( ( key ) => {
					next[ key ] =
						key === 'banner' ? { ...prev.banner, ...patch.banner } : response[ key ];
				} );
				return next;
			};
			setSettings( merge );
			setForm( merge );
		} catch ( e ) {
			setNotice( {
				status: 'error',
				message: __( 'Could not save that change. Please try again.', 'consentaro' ),
			} );
		}
	}, [] );

	const handleImported = useCallback( ( updated ) => {
		const clean = stripTransient( updated );
		setSettings( clean );
		setForm( clean );
	}, [] );

	if ( ! form ) {
		return (
			<div className="consentaro-admin consentaro-admin--loading">
				{ notice ? <p role="alert">{ notice.message }</p> : <Spinner /> }
			</div>
		);
	}

	const welcome = ! settings.welcome_done;
	const showSaveBar = ! welcome && isDirty;
	const site = { settings, status, scanning, scanError, onScan: scan, onFix: saveNow };

	const pages = {
		home: () => <HomePage { ...site } />,
		services: () => <ServicesPage { ...site } form={ form } onChange={ updateField } />,
		banner: () => (
			<>
				<h1>{ __( 'Banner', 'consentaro' ) }</h1>
				<DesignTab
					form={ form }
					onChange={ updateBanner }
					onReset={ resetBanner }
					saving={ saving }
				/>
			</>
		),
		records: () => <RecordsPage form={ form } onChange={ updateField } />,
		settings: () => (
			<>
				<h1>{ __( 'Settings', 'consentaro' ) }</h1>
				<GeneralTab form={ form } onChange={ updateField } />
			</>
		),
		help: () => (
			<GuideTab
				settings={ settings }
				onGoToTab={ ( id ) => {
					window.location.hash = id;
				} }
				onImported={ handleImported }
			/>
		),
	};

	return (
		<div className={ `consentaro-admin ${ showSaveBar ? 'has-save-bar' : '' }` }>
			<Header
				enabled={ !! settings.enabled }
				page={ page }
				welcome={ welcome }
				onSkip={ () => saveNow( { welcome_done: true } ) }
			/>
			<main className="consentaro-main">
				{ notice && (
					<div className="consentaro-admin__notice">
						<Notice status={ notice.status } onRemove={ () => setNotice( null ) }>
							{ notice.message }
						</Notice>
					</div>
				) }
				{ welcome ? (
					<WelcomePage
						form={ form }
						status={ status }
						scanning={ scanning }
						scanError={ scanError }
						saving={ saving }
						onScan={ scan }
						onChange={ updateField }
						onChangeBanner={ updateBanner }
						onFinish={ () => save( { welcome_done: true } ) }
					/>
				) : (
					pages[ page ]()
				) }
			</main>

			{ showSaveBar && (
				<div
					className={ `consentaro-savebar ${ isDirty ? 'is-dirty' : '' }` }
					role="region"
					aria-label={ __( 'Save changes', 'consentaro' ) }
				>
					<span className="consentaro-savebar__status" aria-live="polite">
						{ isDirty
							? __( 'You have unsaved changes', 'consentaro' )
							: __( 'All changes saved', 'consentaro' ) }
					</span>
					<span className="consentaro-savebar__actions">
						{ isDirty && (
							<Button
								variant="tertiary"
								onClick={ discard }
								disabled={ saving }
								__next40pxDefaultSize
							>
								{ __( 'Discard', 'consentaro' ) }
							</Button>
						) }
						<Button
							variant="primary"
							onClick={ () => save() }
							disabled={ saving || ! isDirty }
							__next40pxDefaultSize
						>
							{ saving ? (
								<>
									<Spinner />
									{ __( 'Saving…', 'consentaro' ) }
								</>
							) : (
								__( 'Save changes', 'consentaro' )
							) }
						</Button>
					</span>
				</div>
			) }
		</div>
	);
};

export default App;
