import { PRESETS, isPresetActive } from '../presets';

const PresetPicker = ( { banner, onChange } ) => (
	<div className="consentaro-looks">
		{ PRESETS.map( ( preset ) => {
			const active = isPresetActive( preset, banner );
			return (
				<button
					type="button"
					key={ preset.id }
					className={ `consentaro-looks__item ${ active ? 'is-active' : '' }` }
					aria-pressed={ active }
					onClick={ () =>
						Object.entries( preset.look ).forEach( ( [ key, value ] ) =>
							onChange( key, value )
						)
					}
				>
					<span
						className="consentaro-looks__swatch"
						style={ { background: preset.look.bg } }
						aria-hidden="true"
					>
						<span style={ { background: preset.look.btn_primary_bg } } />
					</span>
					{ preset.label }
				</button>
			);
		} ) }
	</div>
);

export default PresetPicker;
