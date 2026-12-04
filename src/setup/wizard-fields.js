// Pieces the steps of the assistant share: a group of choice cards (radio group, arrow keys) and the register fields of
// a step on the controls of the settings screen.
import { __ } from '@wordpress/i18n';
import { useId } from '@wordpress/element';
import { visibleWizardFields } from './model.mjs';

/**
 * Edition of a starting point at the end of its title: Free comes with Studio, Pro needs Leitvia Pro.
 *
 * @param {Object}       props
 * @param {'free'|'pro'} props.edition Edition.
 */
export function Badge( { edition } ) {
	return (
		<span className={ `leitvia-setup-badge is-${ edition }` }>
			{ 'pro' === edition
				? __( 'Pro', 'leitvia-studio' )
				: __( 'Free', 'leitvia-studio' ) }
		</span>
	);
}

/**
 * Choice cards as one radio group: the chosen card is the one tab stop, the arrow keys move and choose, cards that are
 * not available are skipped and say why.
 *
 * @param {Object}                                                                                                                                                                                props
 * @param {string}                                                                                                                                                                                props.label       Name of the group.
 * @param {string}                                                                                                                                                                                props.value       Value of the chosen card.
 * @param {(value: string) => void}                                                                                                                                                               props.onChange    Called with the value of a chosen card.
 * @param {Array<{value: string, label: string, hint?: string, media?: import('react').ReactNode, disabled?: boolean, reason?: string, badge?: 'free'|'pro', extra?: import('react').ReactNode}>} props.items       Cards.
 * @param {string}                                                                                                                                                                                [props.className] Class of the group.
 */
export function CardGroup( { label, value, onChange, items, className = '' } ) {
	const id = useId();
	const enabled = items.filter( ( item ) => ! item.disabled );
	// Without a chosen card the first one that can be chosen takes the tab stop.
	const stop = enabled.some( ( item ) => item.value === value )
		? value
		: enabled[ 0 ]?.value;

	const onKeyDown = ( event ) => {
		const step = {
			ArrowRight: 1,
			ArrowDown: 1,
			ArrowLeft: -1,
			ArrowUp: -1,
		}[ event.key ];
		if ( ! step || ! enabled.length ) {
			return;
		}
		event.preventDefault();
		const at = enabled.findIndex( ( item ) => item.value === stop );
		const next = enabled[ ( at + step + enabled.length ) % enabled.length ];
		onChange( next.value );
		event.currentTarget
			.closest( '[role="radiogroup"]' )
			.querySelector(
				`[data-value="${ window.CSS.escape( next.value ) }"]`
			)
			?.focus();
	};

	return (
		<div
			role="radiogroup"
			aria-label={ label }
			className={ `leitvia-setup-cards ${ className }`.trim() }
		>
			{ items.map( ( item ) => (
				<div
					key={ item.value }
					className={
						item.disabled
							? 'leitvia-setup-card is-disabled'
							: 'leitvia-setup-card'
					}
				>
					<button
						type="button"
						role="radio"
						aria-checked={ item.value === value }
						aria-disabled={ item.disabled || undefined }
						aria-describedby={
							item.reason ? `${ id }-${ item.value }` : undefined
						}
						data-value={ item.value }
						className={
							item.value === value
								? 'leitvia-setup-card__face is-chosen'
								: 'leitvia-setup-card__face'
						}
						tabIndex={ item.value === stop ? 0 : -1 }
						onClick={ () =>
							! item.disabled && onChange( item.value )
						}
						onKeyDown={ onKeyDown }
					>
						{ item.media }
						{ item.value === value && item.media && (
							<svg
								className="leitvia-setup-card__check"
								width="22"
								height="22"
								viewBox="0 0 24 24"
								fill="none"
								stroke="currentColor"
								strokeWidth="3"
								aria-hidden="true"
								focusable="false"
							>
								<path d="M6 12l4 4 8-8" />
							</svg>
						) }
						<span className="leitvia-setup-card__title">
							{ item.label }
							{ item.badge && <Badge edition={ item.badge } /> }
						</span>
						{ item.hint && (
							<span className="leitvia-setup-card__hint">
								{ item.hint }
							</span>
						) }
						{ item.meta && (
							<span className="leitvia-setup-card__hint">
								{ item.meta }
							</span>
						) }
					</button>
					{ item.reason && (
						<p
							id={ `${ id }-${ item.value }` }
							className="leitvia-setup-card__reason"
						>
							{ item.reason }
						</p>
					) }
					{ item.extra }
				</div>
			) ) }
		</div>
	);
}

/**
 * The register fields of one step on the controls of the settings screen: simple mode shows basic fields without
 * a required one, expert mode all of them. The values live in the draft (company), nothing is saved by the step itself.
 *
 * @param {Object}                    props
 * @param {string}                    props.step   Step name: look, identity or company.
 * @param {string}                    props.title  Name of the step, the name of the group for screen readers.
 * @param {Object}                    props.draft  Draft.
 * @param {(partial: Object) => void} props.update Draft update.
 * @param {Array<Object>}             props.fields Fields of the settings register with a wizard step.
 */
export default function WizardFields( { step, title, draft, update, fields } ) {
	const { SettingsSection } = window.leitviaStudio;
	const company =
		draft.company && ! Array.isArray( draft.company ) ? draft.company : {};
	const shown = visibleWizardFields( fields, step, draft.mode ).map(
		( field ) => ( {
			...field,
			value: field.id in company ? company[ field.id ] : field.value,
			// No reset button: the draft is not saved yet, "Create website" saves it.
			isSet: false,
		} )
	);
	if ( ! shown.length ) {
		return null;
	}
	return (
		<div className="leitvia-setup__fields">
			<SettingsSection
				section={ {
					id: `setup-${ step }`,
					title,
					fields: shown,
					actions: [],
				} }
				mode="expert"
				edits={ {} }
				onChange={ ( edits ) =>
					update( {
						company: Object.fromEntries(
							Object.entries( edits ).filter(
								( [ , value ] ) =>
									undefined !== value && null !== value
							)
						),
					} )
				}
			/>
		</div>
	);
}
