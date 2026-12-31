/*
 * Choice inputs and conditions in the editor (SPEC §8 F10): the Type select, the default and
 * "Show only when", the click and change handlers. The options table is in editor-options.js and the
 * units table in editor-units.js; all are built into assets/editor.js by bin/build, before editor.js.
 * Settings come from perfqtyEditor.choice.
 */
/* eslint-disable no-unused-vars -- Called from editor.js, which is built after this file into one function. */
/* global perfqtySettings, perfqtyRows, perfqtyFieldName, perfqtyRebuildTestFields, perfqtyOptionTemplate, perfqtyUnitTemplate, perfqtyChoiceTexts, perfqtyIsChoice, perfqtyOptionsOf, perfqtyOptionRows, perfqtyUnitsOf, perfqtyUnitRows, perfqtySetupOptions, perfqtySetupUnits, perfqtyRenumberOptions, perfqtyAddOption, perfqtyMoveOption, perfqtySuggestOptionKey, perfqtyAddUnit, perfqtyRemoveUnit */

// Rows' extra data for the test panel's definition: a choice's options, a line's condition.
function perfqtyChoiceExtra( row, data ) {
	if ( row.dataset.perfqtyType ) {
		if ( perfqtyIsChoice( row ) ) {
			data.options = perfqtyOptionsOf( row );
		} else if ( row.dataset.perfqtyType === 'number' ) {
			const units = perfqtyUnitsOf( row );
			if ( units.length ) {
				data.units = units;
			}
		}
		return;
	}
	const sample = {};
	row.querySelectorAll( '[data-perfqty-sample] [name]' ).forEach(
		( field ) => {
			sample[ /\[([a-z_]+)\]$/.exec( field.name )[ 1 ] ] = field.value;
		}
	);
	if ( sample.product_id || sample.label || sample.max_per_order > 1 ) {
		data.sample = sample;
	}
	const select = row.querySelector( '[data-perfqty-condition] select' );
	if ( select && select.value !== '' ) {
		data.show_if = {
			input: select.value,
			is: Array.from(
				row.querySelectorAll(
					'fieldset:not([disabled]) input[type="checkbox"]:checked'
				)
			).map( ( box ) => box.value ),
		};
	}
}

/* ---- The Type select ---- */

function perfqtySetType( row ) {
	const type = row.querySelector( '[name$="[type]"]' ).value;
	const choice = type === 'choice';
	const feet = type === 'feet_inches';
	row.dataset.perfqtyType = type;
	row.querySelector( '.perfqty-unit-cell' ).colSpan = choice ? 5 : 1;
	row.querySelectorAll( '.perfqty-number [name]' ).forEach(
		( field ) => ( field.disabled = choice )
	);
	// Feet and inches: the unit is "ft" and fixed, no whole numbers, no unit switch (F11).
	const unit = row.querySelector( '[name$="[unit]"]' );
	if ( feet ) {
		unit.value = 'ft';
		unit.dataset.perfqtyFeet = '1';
	} else if ( unit.dataset.perfqtyFeet ) {
		unit.value = '';
		delete unit.dataset.perfqtyFeet;
	}
	unit.disabled = choice || feet;
	row.querySelectorAll( '.perfqty-whole [name]' ).forEach(
		( field ) => ( field.disabled = choice || feet )
	);
	row.querySelectorAll( '.perfqty-units [name]' ).forEach(
		( field ) => ( field.disabled = type !== 'number' )
	);
	row.querySelectorAll( '.perfqty-choice [name]' ).forEach(
		( field ) => ( field.disabled = ! choice )
	);
}

/* ---- The default and "Show only when" follow the options ---- */

function perfqtyRebuildDefault( inputRow ) {
	const select = inputRow.querySelector( '.perfqty-default select' );
	const keep = select.value;
	select.textContent = '';
	select.add( new window.Option( perfqtyChoiceTexts().noDefault, '' ) );
	perfqtyOptionsOf( inputRow ).forEach( ( option ) => {
		if ( option.key !== '' ) {
			select.add(
				new window.Option( option.label || option.key, option.key )
			);
		}
	} );
	select.value = keep;
}

function perfqtyChoiceInputs() {
	return perfqtyRows( 'inputs' )
		.filter( perfqtyIsChoice )
		.map( ( row ) => {
			return {
				key: row.querySelector( '[name$="[key]"]' ).value,
				label: row.querySelector( '[name$="[label]"]' ).value,
				options: perfqtyOptionsOf( row ).filter(
					( o ) => o.key !== ''
				),
			};
		} )
		.filter( ( input ) => input.key !== '' );
}

function perfqtyRebuildCondition( row, inputs ) {
	const cell = row.querySelector( '[data-perfqty-condition]' );
	if ( ! cell ) {
		return;
	}
	const select = cell.querySelector( 'select' );
	const chosen = select.value;
	const checked = new Set(
		Array.from( cell.querySelectorAll( 'input:checked' ) ).map(
			( box ) =>
				box.closest( 'fieldset' ).dataset.perfqtyGroup + '/' + box.value
		)
	);
	const name = select.name.replace( '[input]', '[is][]' );
	select.textContent = '';
	select.add( new window.Option( perfqtyChoiceTexts().always, '' ) );
	inputs.forEach( ( input ) =>
		select.add( new window.Option( input.label || input.key, input.key ) )
	);
	select.value = chosen;
	cell.querySelectorAll( 'fieldset' ).forEach( ( node ) => node.remove() );
	inputs.forEach( ( input ) => {
		const group = document.createElement( 'fieldset' );
		group.dataset.perfqtyGroup = input.key;
		const legend = document.createElement( 'legend' );
		legend.className = 'screen-reader-text';
		legend.textContent = perfqtyChoiceTexts().whenIs.replace(
			'%s',
			input.label || input.key
		);
		group.appendChild( legend );
		input.options.forEach( ( option ) => {
			const label = document.createElement( 'label' );
			const box = document.createElement( 'input' );
			box.type = 'checkbox';
			box.name = name;
			box.value = option.key;
			box.checked = checked.has( input.key + '/' + option.key );
			label.append( box, ' ' + ( option.label || option.key ) );
			group.append( label, ' ' );
		} );
		group.hidden = group.disabled = input.key !== select.value;
		cell.appendChild( group );
	} );
}

// Keep every default select and every "Show only when" in step with the inputs and their options.
function perfqtyRebuildChoices() {
	const inputs = perfqtyChoiceInputs();
	perfqtyRows( 'inputs' )
		.filter( perfqtyIsChoice )
		.forEach( perfqtyRebuildDefault );
	perfqtyRows( 'lines' ).forEach( ( row ) =>
		perfqtyRebuildCondition( row, inputs )
	);
	perfqtyRows( 'inputs' ).forEach( perfqtyRenumberOptions );
}

// The test panel's control for a choice input: a select of its options.
function perfqtyChoiceControl( row, typed ) {
	const select = document.createElement( 'select' );
	select.add( new window.Option( perfqtyChoiceTexts().choose, '' ) );
	perfqtyOptionsOf( row ).forEach( ( option ) => {
		if ( option.key !== '' ) {
			select.add(
				new window.Option( option.label || option.key, option.key )
			);
		}
	} );
	const fallback = row.querySelector( '.perfqty-default select' ).value;
	select.value = typed || fallback;
	return select;
}

// A row added by "Add input" or "Add item".
function perfqtyChoiceRowAdded( group, row ) {
	if ( group === 'inputs' ) {
		perfqtySetType( row );
		perfqtySetupOptions( row );
		perfqtySetupUnits( row );
	}
	perfqtyRebuildChoices();
}

function perfqtyChoiceSetup() {
	const blank = perfqtyRows( 'inputs' ).pop();
	perfqtyOptionTemplate.row =
		perfqtyOptionRows( blank )[ 0 ].cloneNode( true );
	perfqtyUnitTemplate.row = perfqtyUnitRows( blank )[ 0 ].cloneNode( true );
	perfqtyRows( 'inputs' ).forEach( ( row ) => {
		perfqtySetType( row );
		perfqtySetupOptions( row );
		perfqtySetupUnits( row );
	} );
	perfqtyRebuildChoices();
	document.addEventListener( 'click', ( event ) => {
		const unitButton = event.target.closest(
			'[data-perfqty-add-unit], [data-perfqty-remove-unit]'
		);
		if ( unitButton ) {
			if ( unitButton.dataset.perfqtyAddUnit ) {
				perfqtyAddUnit( unitButton.closest( 'tr[data-perfqty-type]' ) );
			} else {
				perfqtyRemoveUnit( unitButton );
			}
			return;
		}
		const button = event.target.closest(
			'[data-perfqty-option-action], [data-perfqty-add-option]'
		);
		if ( ! button ) {
			return;
		}
		if ( button.dataset.perfqtyAddOption ) {
			perfqtyAddOption( button.closest( 'tr[data-perfqty-type]' ) );
		} else if ( button.getAttribute( 'aria-disabled' ) !== 'true' ) {
			perfqtyMoveOption( button );
		}
	} );
	document.addEventListener( 'input', ( event ) => {
		const row = event.target.closest( 'tr[data-perfqty-option-row]' );
		if ( ! row ) {
			return;
		}
		if ( perfqtyFieldName( event.target ) === 'label' ) {
			perfqtySuggestOptionKey( event.target );
		}
		perfqtyRebuildTestFields();
	} );
	document.addEventListener( 'change', ( event ) => {
		const row = event.target.closest( 'tr[data-perfqty-type]' );
		if ( row && perfqtyFieldName( event.target ) === 'type' ) {
			perfqtySetType( row );
			perfqtyRebuildTestFields();
		} else if ( event.target.closest( '[data-perfqty-condition]' ) ) {
			perfqtyRebuildChoices();
		}
	} );
}
