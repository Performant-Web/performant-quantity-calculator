/*
 * Choice inputs and conditions in the editor (SPEC §8 F10): the Type select, the options table and
 * "Show only when". Built into assets/editor.js by bin/build, before editor.js, whose functions it uses.
 * Settings come from perfqtyEditor.choice.
 */
/* eslint-disable no-unused-vars -- Called from editor.js, which is built after this file into one function. */
/* global perfqtySettings, perfqtyRows, perfqtyFieldName, perfqtySuggest, perfqtyRebuildTestFields, perfqtyIdFromName */
const perfqtyOptionTemplate = { row: null };
const perfqtyUnitTemplate = { row: null };

function perfqtyChoiceTexts() {
	return perfqtySettings.choice.labels;
}

function perfqtyOptionRows( inputRow ) {
	return Array.from(
		inputRow.querySelectorAll( 'table[data-perfqty-options] > tbody > tr' )
	);
}

function perfqtyIsChoice( inputRow ) {
	return inputRow.dataset.perfqtyType === 'choice';
}

// What a row of the options table holds: key, label, value (text).
function perfqtyOptionData( optionRow ) {
	const data = {};
	optionRow.querySelectorAll( '[name]' ).forEach( ( field ) => {
		data[ perfqtyFieldName( field ) ] = field.value;
	} );
	return data;
}

function perfqtyIsBlankOption( data ) {
	return Object.keys( perfqtySettings.choice.blank ).every(
		( name ) =>
			( data[ name ] ?? '' ) === perfqtySettings.choice.blank[ name ]
	);
}

// The options a choice input holds, as the save reads them (untouched blank rows left out).
function perfqtyOptionsOf( inputRow ) {
	return perfqtyOptionRows( inputRow )
		.map( perfqtyOptionData )
		.filter( ( data ) => ! perfqtyIsBlankOption( data ) );
}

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

/* ---- The options table ---- */

function perfqtyOptionName( optionRow ) {
	const label = optionRow.querySelector( '[name$="[label]"]' ).value.trim();
	return label || perfqtyChoiceTexts().option;
}

function perfqtyRenumberOptions( inputRow ) {
	const rows = perfqtyOptionRows( inputRow );
	const i = perfqtyRows( 'inputs' ).indexOf( inputRow );
	rows.forEach( ( optionRow, j ) => {
		optionRow.querySelectorAll( '[name]' ).forEach( ( field ) => {
			field.name = field.name.replace(
				/^perfqty\[inputs\]\[\d+\]\[options\]\[\d+\]/,
				'perfqty[inputs][' + i + '][options][' + j + ']'
			);
			const id = perfqtyIdFromName( field.name );
			optionRow
				.querySelectorAll( 'label[for="' + field.id + '"]' )
				.forEach( ( label ) => ( label.htmlFor = id ) );
			field.id = id;
		} );
		optionRow
			.querySelectorAll( '[data-perfqty-option-action]' )
			.forEach( ( button ) => {
				button.setAttribute(
					'aria-label',
					perfqtyChoiceTexts()[
						button.dataset.perfqtyOptionAction
					].replace( '%s', perfqtyOptionName( optionRow ) )
				);
			} );
		const up = optionRow.querySelector(
			'[data-perfqty-option-action="up"]'
		);
		if ( up ) {
			up.setAttribute( 'aria-disabled', String( j === 0 ) );
			optionRow
				.querySelector( '[data-perfqty-option-action="down"]' )
				.setAttribute(
					'aria-disabled',
					String( j === rows.length - 1 )
				);
		}
	} );
	const add = inputRow.querySelector( '[data-perfqty-add-option]' );
	if ( add ) {
		add.disabled = rows.length >= perfqtySettings.choice.maxOptions;
	}
}

function perfqtyOptionButtons( optionRow ) {
	const cell = document.createElement( 'td' );
	[ 'up', 'down', 'remove' ].forEach( ( action ) => {
		const button = document.createElement( 'button' );
		button.type = 'button';
		button.className = 'button';
		button.dataset.perfqtyOptionAction = action;
		button.textContent = perfqtySettings.labels[ action + 'Text' ];
		cell.append( button, ' ' );
	} );
	optionRow.appendChild( cell );
}

function perfqtySetupOptions( inputRow ) {
	const table = inputRow.querySelector( 'table[data-perfqty-options]' );
	if ( ! table || table.dataset.perfqtyReady ) {
		return;
	}
	table.dataset.perfqtyReady = '1';
	perfqtyOptionRows( inputRow ).forEach( perfqtyOptionButtons );
	table.tHead.rows[ 0 ].appendChild(
		document.createElement( 'th' )
	).innerHTML =
		'<span class="screen-reader-text">' +
		perfqtySettings.labels.actions +
		'</span>';
	const add = document.createElement( 'button' );
	add.type = 'button';
	add.className = 'button';
	add.dataset.perfqtyAddOption = '1';
	add.textContent = perfqtyChoiceTexts().addText;
	table.parentNode.after( add );
	perfqtyRenumberOptions( inputRow );
}

function perfqtyAddOption( inputRow ) {
	const row = perfqtyOptionTemplate.row.cloneNode( true );
	row.querySelectorAll( '[name]' ).forEach( ( field ) => {
		field.value = '';
		field.disabled = false;
		field.removeAttribute( 'aria-invalid' );
		delete field.dataset.perfqtySuggested;
	} );
	row.querySelectorAll( 'p.error-message' ).forEach( ( node ) =>
		node.remove()
	);
	perfqtyOptionButtons( row );
	inputRow
		.querySelector( 'table[data-perfqty-options] > tbody' )
		.appendChild( row );
	perfqtyRenumberOptions( inputRow );
	row.querySelector( 'input' ).focus();
	perfqtyRebuildTestFields();
}

function perfqtyMoveOption( button ) {
	const row = button.closest( 'tr' );
	const action = button.dataset.perfqtyOptionAction;
	const inputRow = row.closest( 'tr[data-perfqty-type]' );
	if ( action === 'remove' ) {
		row.remove();
		perfqtyRenumberOptions( inputRow );
		inputRow.querySelector( '[data-perfqty-add-option]' ).focus();
	} else {
		const sibling =
			action === 'up'
				? row.previousElementSibling
				: row.nextElementSibling;
		if ( ! sibling ) {
			return;
		}
		row.parentNode.insertBefore(
			row,
			action === 'up' ? sibling : sibling.nextSibling
		);
		perfqtyRenumberOptions( inputRow );
		row.querySelector(
			'[data-perfqty-option-action="' + action + '"]'
		).focus();
	}
	perfqtyRebuildTestFields();
}

function perfqtySuggestOptionKey( field ) {
	const row = field.closest( 'tr' );
	const keyField = row.querySelector( '[name$="[key]"]' );
	if (
		keyField.value !== '' &&
		keyField.value !== keyField.dataset.perfqtySuggested
	) {
		return;
	}
	const taken = perfqtyOptionRows( row.closest( 'tr[data-perfqty-type]' ) )
		.filter( ( other ) => other !== row )
		.map( ( other ) => other.querySelector( '[name$="[key]"]' ).value );
	keyField.value = perfqtySuggest( field.value, taken, [] );
	keyField.dataset.perfqtySuggested = keyField.value;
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

/* ---- The other units table (F11) ---- */

function perfqtyUnitRows( inputRow ) {
	return Array.from(
		inputRow.querySelectorAll( 'table[data-perfqty-units] > tbody > tr' )
	);
}

// The other units an input holds, as the save reads them (untouched blank rows left out).
function perfqtyUnitsOf( inputRow ) {
	return perfqtyUnitRows( inputRow )
		.map( ( row ) => {
			const data = {};
			row.querySelectorAll( '[name]' ).forEach( ( field ) => {
				data[ perfqtyFieldName( field ) ] = field.value;
			} );
			return data;
		} )
		.filter( ( data ) => data.unit !== '' || data.factor !== '' );
}

function perfqtyRenumberUnits( inputRow ) {
	perfqtyUnitRows( inputRow ).forEach( ( row, j ) => {
		const fields = Array.from( row.querySelectorAll( '[name]' ) );
		fields.forEach( ( field ) => {
			field.name = field.name.replace(
				/\[units\]\[\d+\]/,
				'[units][' + j + ']'
			);
			field.id = perfqtyIdFromName( field.name );
		} );
		row.querySelectorAll( 'label' ).forEach(
			( label, k ) => ( label.htmlFor = fields[ k ].id )
		);
	} );
	const add = inputRow.querySelector( '[data-perfqty-add-unit]' );
	if ( add ) {
		add.disabled =
			perfqtyUnitRows( inputRow ).length >= perfqtySettings.units.max;
	}
}

function perfqtyUnitButton( row ) {
	const button = document.createElement( 'button' );
	button.type = 'button';
	button.className = 'button';
	button.dataset.perfqtyRemoveUnit = '1';
	button.textContent = '\u00d7';
	const name = row.querySelector( '[name$="[unit]"]' ).value;
	button.setAttribute(
		'aria-label',
		perfqtySettings.units.labels.remove.replace(
			'%s',
			name || perfqtySettings.units.labels.unit
		)
	);
	row.appendChild( document.createElement( 'td' ) ).appendChild( button );
}

function perfqtySetupUnits( inputRow ) {
	const table = inputRow.querySelector( 'table[data-perfqty-units]' );
	if ( ! table || table.dataset.perfqtyReady ) {
		return;
	}
	table.dataset.perfqtyReady = '1';
	table.tHead.rows[ 0 ].appendChild( document.createElement( 'th' ) );
	perfqtyUnitRows( inputRow ).forEach( perfqtyUnitButton );
	const add = document.createElement( 'button' );
	add.type = 'button';
	add.className = 'button';
	add.dataset.perfqtyAddUnit = '1';
	add.textContent = perfqtySettings.units.labels.addText;
	table.after( add );
	perfqtyRenumberUnits( inputRow );
}

function perfqtyAddUnit( inputRow ) {
	const row = perfqtyUnitTemplate.row.cloneNode( true );
	row.querySelectorAll( '[name]' ).forEach( ( field ) => {
		field.value = '';
		field.disabled = false;
		field.removeAttribute( 'aria-invalid' );
	} );
	row.querySelectorAll( 'p.error-message' ).forEach( ( node ) =>
		node.remove()
	);
	perfqtyUnitButton( row );
	inputRow
		.querySelector( 'table[data-perfqty-units] > tbody' )
		.appendChild( row );
	perfqtyRenumberUnits( inputRow );
	row.querySelector( 'input' ).focus();
	perfqtyRebuildTestFields();
}

function perfqtyRemoveUnit( button ) {
	const inputRow = button.closest( 'tr[data-perfqty-type]' );
	button.closest( 'tr' ).remove();
	perfqtyRenumberUnits( inputRow );
	inputRow.querySelector( '[data-perfqty-add-unit]' ).focus();
	perfqtyRebuildTestFields();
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
