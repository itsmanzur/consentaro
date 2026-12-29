import {
	Card,
	CardBody,
	CardFooter,
	CardHeader,
	SelectControl,
	TextControl,
	TextareaControl,
	RangeControl,
	ToggleControl,
	Button,
	Dropdown,
	ColorPicker,
	ColorIndicator,
	BaseControl,
	__experimentalHStack as HStack,
	__experimentalVStack as VStack,
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { checkContrast } from './contrast';
import PresetPicker from './PresetPicker';
import SitePreview from './SitePreview';

const admin = window.consentaroAdmin || {};
const DEFAULTS = admin.defaults || {};

// A label equal to the built-in default is shown blank (with the default as
// placeholder), so "use the default" and "customized" are visibly different.
const customLabel = ( value, fallback ) =>
	! value || value === fallback ? '' : value;

const SectionHeading = ( { children } ) => (
	<h3 className="consentaro-admin__section-heading">{ children }</h3>
);

const ContrastBadge = ( { fg, bg } ) => {
	const { ratio, passes } = checkContrast( fg, bg );
	if ( ratio === null ) {
		return null;
	}
	const value = ratio.toFixed( 1 );
	return (
		<span
			className={ `consentaro-contrast ${ passes ? 'is-pass' : 'is-fail' }` }
			title={ sprintf(
				/* translators: %s: contrast ratio, e.g. 4.6 */
				__( 'Contrast ratio %s:1 (WCAG AA needs 4.5:1)', 'consentaro' ),
				value
			) }
		>
			<span aria-hidden="true">{ passes ? '✓' : '✕' }</span>
			<span>
				{ passes
					? __( 'AA pass', 'consentaro' )
					: __( 'AA fail', 'consentaro' ) }
			</span>
			<span className="consentaro-contrast__ratio">{ value }:1</span>
		</span>
	);
};

const ColorField = ( { label, color, onChange, contrastWith } ) => (
	<BaseControl
		label={ label }
		id={ `consentaro-color-${ label }` }
		className="consentaro-admin__color-field"
		__nextHasNoMarginBottom
	>
		<div className="consentaro-admin__color-row">
			<Dropdown
				className="consentaro-admin__color-dropdown"
				contentClassName="consentaro-admin__color-popover"
				popoverProps={ { placement: 'bottom-start' } }
				renderToggle={ ( { isOpen, onToggle } ) => (
					<Button
						onClick={ onToggle }
						aria-expanded={ isOpen }
						className="consentaro-admin__color-toggle"
						variant="secondary"
						__next40pxDefaultSize
					>
						<ColorIndicator colorValue={ color } />
						<code>{ color }</code>
					</Button>
				) }
				renderContent={ () => (
					<ColorPicker
						color={ color }
						onChange={ onChange }
						enableAlpha={ false }
						defaultValue={ color }
					/>
				) }
			/>
			{ contrastWith && <ContrastBadge fg={ color } bg={ contrastWith } /> }
		</div>
	</BaseControl>
);

const Preview = ( { banner } ) => {
	const [ device, setDevice ] = useState( 'desktop' );
	const [ view, setView ] = useState( 'banner' );
	const group = ( label, value, onPick, options ) => (
		<div className="consentaro-toggle" role="group" aria-label={ label }>
			{ options.map( ( [ id, text ] ) => (
				<button
					type="button"
					key={ id }
					aria-pressed={ value === id }
					onClick={ () => onPick( id ) }
				>
					{ text }
				</button>
			) ) }
		</div>
	);

	return (
		<div className="consentaro-admin__preview">
			<div className="consentaro-admin__preview-label">
				{ group( __( 'What to preview', 'consentaro' ), view, setView, [
					[ 'banner', __( 'Banner', 'consentaro' ) ],
					[ 'modal', __( 'Choices', 'consentaro' ) ],
					[ 'after', __( 'Afterwards', 'consentaro' ) ],
				] ) }
				{ group( __( 'Preview device size', 'consentaro' ), device, setDevice, [
					[ 'desktop', __( 'Desktop', 'consentaro' ) ],
					[ 'mobile', __( 'Mobile', 'consentaro' ) ],
				] ) }
			</div>
			<SitePreview banner={ banner } view={ view } device={ device } />
		</div>
	);
};

const DesignTab = ( { form, onChange, onReset, saving } ) => {
	const banner = form.banner || {};
	const pages = Array.isArray( admin.pages ) ? admin.pages : [];

	const bg = banner.bg || '#ffffff';
	const btnBg = banner.btn_primary_bg || '#0E7C66';
	const btn2Bg = banner.btn_secondary_bg || '#f0f0f1';
	const pairs = [
		[ banner.text_color || '#1a1a1a', bg ],
		[ banner.btn_primary_text || '#ffffff', btnBg ],
		...( banner.equal_buttons
			? []
			: [ [ banner.btn_secondary_text || '#1a1a1a', btn2Bg ] ] ),
	];
	const anyFail = pairs.some( ( [ fg, back ] ) => ! checkContrast( fg, back ).passes );

	const pageOptions = [
		{ label: __( '— None —', 'consentaro' ), value: '0' },
		...pages.map( ( page ) => ( { label: page.title, value: String( page.id ) } ) ),
	];
	const selectedPage = String( banner.privacy_page_id || 0 );
	// wp_localize_script stringifies numbers, so normalize before comparing.
	const corePrivacyId = Number( admin.privacyPageId ) || 0;
	const canSuggestPage =
		corePrivacyId > 0 &&
		selectedPage === '0' &&
		pages.some( ( page ) => Number( page.id ) === corePrivacyId );

	return (
		<div className="consentaro-admin__design">
			<Card className="consentaro-admin__card">
				<CardHeader>
					<strong>{ __( 'Banner', 'consentaro' ) }</strong>
					<span className="consentaro-admin__card-sub">
						{ __( 'Position, copy, colors, shape & layout', 'consentaro' ) }
					</span>
				</CardHeader>
				<CardBody>
					<VStack spacing={ 4 }>
						<div className="consentaro-admin__field">
							<BaseControl
								label={ __( 'Style', 'consentaro' ) }
								help={ __(
									'Changes colors and corners. Your text and position stay as they are.',
									'consentaro'
								) }
								__nextHasNoMarginBottom
							>
								<PresetPicker banner={ banner } onChange={ onChange } />
							</BaseControl>
						</div>

						<div className="consentaro-admin__section-group">
							<SectionHeading>{ __( 'Content', 'consentaro' ) }</SectionHeading>

							<div className="consentaro-admin__field consentaro-admin__field--narrow">
								<SelectControl
									label={ __( 'Position', 'consentaro' ) }
									value={ banner.position || 'bottom' }
									options={ [
										{
											label: __( 'Card, bottom left', 'consentaro' ),
											value: 'bottom-left',
										},
										{
											label: __( 'Card, bottom right', 'consentaro' ),
											value: 'bottom-right',
										},
										{ label: __( 'Bottom bar', 'consentaro' ), value: 'bottom' },
										{ label: __( 'Top bar', 'consentaro' ), value: 'top' },
										{ label: __( 'Middle of the screen', 'consentaro' ), value: 'modal' },
									] }
									onChange={ ( position ) => onChange( 'position', position ) }
									__nextHasNoMarginBottom
									__next40pxDefaultSize
								/>
							</div>

							<TextControl
								label={ __( 'Heading', 'consentaro' ) }
								value={ banner.title || '' }
								maxLength={ 80 }
								onChange={ ( v ) => onChange( 'title', v ) }
								help={ __( 'Leave blank for no heading.', 'consentaro' ) }
								__nextHasNoMarginBottom
								__next40pxDefaultSize
							/>

							<TextareaControl
								label={ __( 'Banner text', 'consentaro' ) }
								value={ banner.text || '' }
								onChange={ ( text ) => onChange( 'text', text ) }
								rows={ 3 }
								__nextHasNoMarginBottom
							/>

							<div className="consentaro-admin__field-grid consentaro-admin__field-grid--3">
								<TextControl
									label={ __( 'Accept button', 'consentaro' ) }
									value={ customLabel( banner.label_accept, DEFAULTS.label_accept ) }
									placeholder={ DEFAULTS.label_accept }
									maxLength={ 40 }
									onChange={ ( v ) => onChange( 'label_accept', v ) }
									__nextHasNoMarginBottom
									__next40pxDefaultSize
								/>
								<TextControl
									label={ __( 'Reject button', 'consentaro' ) }
									value={ customLabel( banner.label_deny, DEFAULTS.label_deny ) }
									placeholder={ DEFAULTS.label_deny }
									maxLength={ 40 }
									onChange={ ( v ) => onChange( 'label_deny', v ) }
									__nextHasNoMarginBottom
									__next40pxDefaultSize
								/>
								<TextControl
									label={ __( 'Choose button', 'consentaro' ) }
									value={ customLabel( banner.label_customize, DEFAULTS.label_customize ) }
									placeholder={ DEFAULTS.label_customize }
									maxLength={ 40 }
									onChange={ ( v ) => onChange( 'label_customize', v ) }
									__nextHasNoMarginBottom
									__next40pxDefaultSize
								/>
							</div>
							<p className="consentaro-admin__field-help">
								{ __(
									'Leave a button blank to use its default label.',
									'consentaro'
								) }
							</p>

							<div className="consentaro-admin__field-grid">
								<SelectControl
									label={ __( 'Privacy policy page', 'consentaro' ) }
									value={ selectedPage }
									options={ pageOptions }
									onChange={ ( id ) =>
										onChange( 'privacy_page_id', parseInt( id, 10 ) || 0 )
									}
									help={ __(
										'Adds a “Privacy Policy” link to the banner.',
										'consentaro'
									) }
									__nextHasNoMarginBottom
									__next40pxDefaultSize
								/>
								<TextControl
									label={ __( 'Or a custom URL', 'consentaro' ) }
									type="url"
									value={ banner.privacy_url || '' }
									placeholder="https://"
									onChange={ ( v ) => onChange( 'privacy_url', v ) }
									help={ __(
										'Used only when no page is chosen.',
										'consentaro'
									) }
									__nextHasNoMarginBottom
									__next40pxDefaultSize
								/>
							</div>
							{ canSuggestPage && (
								<Button
									variant="link"
									onClick={ () =>
										onChange( 'privacy_page_id', corePrivacyId )
									}
								>
									{ __(
										'Use my site’s Privacy Policy page',
										'consentaro'
									) }
								</Button>
							) }
						</div>

						<div className="consentaro-admin__section-group">
							<SectionHeading>{ __( 'Fair choice', 'consentaro' ) }</SectionHeading>
							<ToggleControl
								label={ __( 'Accept and Reject look the same', 'consentaro' ) }
								help={ __(
									'Privacy regulators in Europe expect rejecting to be as easy as accepting.',
									'consentaro'
								) }
								checked={ !! banner.equal_buttons }
								onChange={ ( v ) => onChange( 'equal_buttons', v ) }
								__nextHasNoMarginBottom
							/>
							<ToggleControl
								label={ __( 'Keep a “Cookie settings” button on every page', 'consentaro' ) }
								help={ __(
									'Appears once a visitor has chosen, so they can change their mind. You can also place [consentaro_settings] in your footer.',
									'consentaro'
								) }
								checked={ !! banner.reopen_button }
								onChange={ ( v ) => onChange( 'reopen_button', v ) }
								__nextHasNoMarginBottom
							/>
						</div>

						<div className="consentaro-admin__section-group">
							<SectionHeading>{ __( 'Colors', 'consentaro' ) }</SectionHeading>

							<div className="consentaro-admin__colors">
								<ColorField
									label={ __( 'Background', 'consentaro' ) }
									color={ bg }
									onChange={ ( v ) => onChange( 'bg', v ) }
								/>
								<ColorField
									label={ __( 'Text', 'consentaro' ) }
									color={ banner.text_color || '#1a1a1a' }
									contrastWith={ bg }
									onChange={ ( v ) => onChange( 'text_color', v ) }
								/>
								<ColorField
									label={ __( 'Button background', 'consentaro' ) }
									color={ btnBg }
									onChange={ ( v ) => onChange( 'btn_primary_bg', v ) }
								/>
								<ColorField
									label={ __( 'Button text', 'consentaro' ) }
									color={ banner.btn_primary_text || '#ffffff' }
									contrastWith={ btnBg }
									onChange={ ( v ) => onChange( 'btn_primary_text', v ) }
								/>
								{ ! banner.equal_buttons && (
									<>
										<ColorField
											label={ __( 'Secondary button background', 'consentaro' ) }
											color={ btn2Bg }
											onChange={ ( v ) => onChange( 'btn_secondary_bg', v ) }
										/>
										<ColorField
											label={ __( 'Secondary button text', 'consentaro' ) }
											color={ banner.btn_secondary_text || '#1a1a1a' }
											contrastWith={ btn2Bg }
											onChange={ ( v ) => onChange( 'btn_secondary_text', v ) }
										/>
									</>
								) }
							</div>
							<p
								className={ `consentaro-admin__field-help consentaro-contrast-summary ${
									anyFail ? 'is-fail' : 'is-pass'
								}` }
							>
								{ anyFail
									? __(
											'Some text/background pairs are below WCAG AA (4.5:1) and may be hard to read. This is a warning — you can still save.',
											'consentaro'
									  )
									: __(
											'All text and button colors meet WCAG AA contrast (4.5:1).',
											'consentaro'
									  ) }
							</p>
						</div>

						<div className="consentaro-admin__section-group">
							<SectionHeading>{ __( 'Shape & size', 'consentaro' ) }</SectionHeading>

							<div className="consentaro-admin__field-grid">
								<RangeControl
									label={ __( 'Banner corner radius', 'consentaro' ) }
									value={ banner.border_radius ?? 8 }
									onChange={ ( v ) => onChange( 'border_radius', v ) }
									min={ 0 }
									max={ 24 }
									__nextHasNoMarginBottom
								/>

								<RangeControl
									label={ __( 'Button corner radius', 'consentaro' ) }
									value={ banner.btn_border_radius ?? 4 }
									onChange={ ( v ) => onChange( 'btn_border_radius', v ) }
									min={ 0 }
									max={ 24 }
									__nextHasNoMarginBottom
								/>
							</div>

							<RangeControl
								label={ __( 'Font size', 'consentaro' ) }
								value={ banner.font_size ?? 13 }
								onChange={ ( v ) => onChange( 'font_size', v ) }
								min={ 11 }
								max={ 18 }
								__nextHasNoMarginBottom
							/>
						</div>

						<div className="consentaro-admin__section-group">
							<SectionHeading>{ __( 'Layout', 'consentaro' ) }</SectionHeading>

							<div className="consentaro-admin__field-grid">
								<ToggleGroupControl
									label={ __( 'Button layout', 'consentaro' ) }
									value={ banner.btn_layout || 'inline' }
									onChange={ ( v ) => onChange( 'btn_layout', v ) }
									isBlock
									__nextHasNoMarginBottom
								>
									<ToggleGroupControlOption
										value="inline"
										label={ __( 'Inline', 'consentaro' ) }
									/>
									<ToggleGroupControlOption
										value="stacked"
										label={ __( 'Stacked', 'consentaro' ) }
									/>
								</ToggleGroupControl>

								<ToggleGroupControl
									label={ __( 'Button alignment', 'consentaro' ) }
									value={ banner.btn_align || 'left' }
									onChange={ ( v ) => onChange( 'btn_align', v ) }
									isBlock
									__nextHasNoMarginBottom
								>
									<ToggleGroupControlOption
										value="left"
										label={ __( 'Left', 'consentaro' ) }
									/>
									<ToggleGroupControlOption
										value="center"
										label={ __( 'Center', 'consentaro' ) }
									/>
									<ToggleGroupControlOption
										value="right"
										label={ __( 'Right', 'consentaro' ) }
									/>
								</ToggleGroupControl>
							</div>
							<p className="consentaro-admin__field-help">
								{ __(
									'Alignment is most visible with stacked buttons or the center modal position.',
									'consentaro'
								) }
							</p>
						</div>
					</VStack>
				</CardBody>
				<CardFooter className="consentaro-admin__footer">
					<HStack justify="flex-start">
						<Button
							variant="tertiary"
							disabled={ saving }
							onClick={ onReset }
							__next40pxDefaultSize
						>
							{ __( 'Reset to defaults', 'consentaro' ) }
						</Button>
					</HStack>
				</CardFooter>
			</Card>

			<Preview banner={ banner } />
		</div>
	);
};

export default DesignTab;
