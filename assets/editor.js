/* Built by bin/build from assets/src/list.js assets/src/editor-options.js assets/src/editor-units.js assets/src/editor-choice.js and assets/src/editor.js. Do not edit. */
( function () {
'use strict';
/*
 * Draws the answer of POST /preview or POST /calculate (SPEC §8 F4, "What the shopper sees").
 * Built into assets/editor.js and assets/calculator.js by bin/build; it has no global of its own.
 * Every field is set as text, except the three that are WooCommerce's wc_price() markup from our own server.
 * @param tag
 * @param text
 * @param className
 */
function perfqtyEl( tag, text, className ) {
	const node = document.createElement( tag );
	if ( text ) {
		node.textContent = text;
	}
	if ( className ) {
		node.className = className;
	}
	return node;
}

// The heading goes in data-label, which calculator.css shows before the value below 600 px, where the thead is hidden.
// A cell with no value gets none, so no heading stands alone.
function perfqtyCell( row, label, html, text ) {
	const cell = document.createElement( 'td' );
	if ( label && ( html || text ) ) {
		cell.dataset.label = label;
	}
	if ( html ) {
		cell.innerHTML = html;
	} else if ( text ) {
		cell.textContent = text;
	}
	row.appendChild( cell );
	return cell;
}

function perfqtyItem( row ) {
	const cell = document.createElement( 'td' );
	let label = perfqtyEl( 'span', row.label );
	if ( row.url ) {
		label = perfqtyEl( 'a', row.label );
		label.href = row.url;
	}
	cell.appendChild( label );
	if ( row.explain ) {
		cell.appendChild( perfqtyEl( 'p', row.explain, 'perfqty-explain' ) );
	}
	cell.appendChild( perfqtyEl( 'p', row.working, 'perfqty-working' ) );
	return cell;
}

// A row with a saving shows the struck regular total, then the total (F9); a row without one is as in v0.1.
function perfqtyTotalCell( tr, row, labels ) {
	if ( ! row.regular_total_html ) {
		perfqtyCell( tr, labels.total, row.total_html );
		return;
	}
	const cell = perfqtyCell( tr, labels.total, row.total_html );
	const del = perfqtyEl( 'del' );
	del.appendChild(
		perfqtyEl( 'span', labels.regularTotal + ' ', 'screen-reader-text' )
	);
	del.appendChild( perfqtyEl( 'span' ) ).innerHTML = row.regular_total_html;
	cell.insertBefore( del, cell.firstChild );
	cell.insertBefore( document.createTextNode( ' ' ), del.nextSibling );
}

function perfqtyTable( rows, labels ) {
	const table = perfqtyEl( 'table', '', 'perfqty-list' );
	const head = table.createTHead().insertRow();
	[ labels.item, labels.quantity, labels.price, labels.total ].forEach(
		( text ) => {
			head.appendChild( perfqtyEl( 'th', text ) ).scope = 'col';
		}
	);
	const body = table.createTBody();
	rows.forEach( ( row ) => {
		const tr = body.insertRow();
		tr.appendChild( perfqtyItem( row ) );
		perfqtyCell( tr, labels.quantity, '', String( row.quantity ) );
		if ( row.state === 'ok' ) {
			perfqtyCell( tr, labels.price, row.price_html );
			perfqtyTotalCell( tr, row, labels );
		} else {
			perfqtyCell( tr, labels.price, '', row.state_text );
			perfqtyCell( tr, labels.total, '', '' );
		}
	} );
	return table;
}

// The line numbers of the ticked samples in a drawn list (F12).
// eslint-disable-next-line no-unused-vars -- used by the script it is built into.
function perfqtyTicked( region ) {
	return Array.from(
		region.querySelectorAll( 'input[data-perfqty-sample]:checked' )
	).map( ( box ) => Number( box.dataset.perfqtySample ) );
}

// Under the table, one check box per sample; a sample that is not ok is disabled with its state text beside it (F12).
function perfqtySamples( samples, labels, onTick ) {
	const group = perfqtyEl( 'fieldset', '', 'perfqty-samples' );
	group.appendChild( perfqtyEl( 'legend', labels.samples ) );
	samples.forEach( ( sample ) => {
		const ok = sample.state === 'ok';
		const label = perfqtyEl( 'label', '', 'perfqty-sample' );
		const box = document.createElement( 'input' );
		box.type = 'checkbox';
		box.dataset.perfqtySample = String( sample.line );
		box.checked = ok && !! sample.selected;
		box.disabled = ! ok;
		box.addEventListener( 'change', onTick );
		label.appendChild( box );
		label.appendChild(
			document.createTextNode(
				' ' + labels.addSample.replace( '%s', sample.label ) + ' '
			)
		);
		if ( ok ) {
			label.appendChild( perfqtyEl( 'span' ) ).innerHTML =
				sample.price_html || '';
		} else {
			label.appendChild(
				perfqtyEl( 'span', sample.state_text, 'perfqty-state' )
			);
		}
		group.appendChild( label );
	} );
	return group;
}

// eslint-disable-next-line no-unused-vars -- used by the script it is built into.
function drawList( region, answer, labels, onTick ) {
	region.textContent = '';
	const rows = Array.isArray( answer.rows ) ? answer.rows : [];
	if ( rows.length ) {
		region.appendChild( perfqtyTable( rows, labels ) );
		if ( Array.isArray( answer.samples ) && answer.samples.length ) {
			region.appendChild(
				perfqtySamples( answer.samples, labels, onTick )
			);
		}
		const total = perfqtyEl( 'p', '', 'perfqty-total' );
		total.appendChild( document.createTextNode( labels.estimated + ' ' ) );
		total.appendChild( perfqtyEl( 'span' ) ).innerHTML =
			answer.total_html || '';
		total.appendChild( document.createTextNode( '. ' + labels.delivery ) );
		region.appendChild( total );
		if ( answer.saving_html && labels.save ) {
			const parts = labels.save.split( '%s' );
			const save = perfqtyEl( 'p', '', 'perfqty-saving' );
			save.appendChild( document.createTextNode( parts[ 0 ] ) );
			save.appendChild( perfqtyEl( 'span' ) ).innerHTML =
				answer.saving_html;
			save.appendChild( document.createTextNode( parts[ 1 ] || '' ) );
			region.appendChild( save );
		}
	} else {
		region.appendChild( perfqtyEl( 'p', labels.nothing ) );
	}
	region.appendChild( perfqtyEl( 'p', answer.note, 'perfqty-note' ) );
}
/*
 * The options table of a choice input in the editor (SPEC §8 F10): read, add, move, remove, the key suggestion.
 * Built into assets/editor.js by bin/build, before editor-choice.js and editor.js, whose functions it uses.
 * Settings come from perfqtyEditor.choice.
 */
/* eslint-disable no-unused-vars -- Called from editor-choice.js and editor.js, built after this file into one function. */
/* global perfqtySettings, perfqtyRows, perfqtyFieldName, perfqtySuggest, perfqtyRebuildTestFields, perfqtyIdFromName, perfqtyRebuildChoices, perfqtyOptionTemplate */
const perfqtyOptionTemplate = { row: null };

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

/* ---- The options table ---- */

// A row button: the visible text hidden from screen readers, and the full name (which contains it) in its place.
function perfqtyButtonContent( button, visible, name ) {
	const shown = document.createElement( 'span' );
	shown.setAttribute( 'aria-hidden', 'true' );
	shown.textContent = visible;
	const hidden = document.createElement( 'span' );
	hidden.className = 'screen-reader-text';
	hidden.textContent = name;
	button.replaceChildren( shown, hidden );
}

function perfqtyButtonName( button, name ) {
	button.querySelector( '.screen-reader-text' ).textContent = name;
}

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
				perfqtyButtonName(
					button,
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
		const text = perfqtySettings.labels[ action + 'Text' ];
		perfqtyButtonContent( button, text, text );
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
/*
 * The "Other units" table of a number input in the editor (SPEC §8 F11): read, add, remove.
 * Built into assets/editor.js by bin/build, before editor-choice.js and editor.js, whose functions it uses.
 */
/* eslint-disable no-unused-vars -- Called from editor-choice.js and editor.js, built after this file into one function. */
/* global perfqtySettings, perfqtyFieldName, perfqtyIdFromName, perfqtyRebuildTestFields */
const perfqtyUnitTemplate = { row: null };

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
/*
 * The calculator editor: row buttons, key suggestions and the test panel (SPEC §8 F1).
 * Built with list.js into assets/editor.js by bin/build. Settings come from perfqtyEditor.
 */
/* global drawList, perfqtyTicked, perfqtyChoiceExtra, perfqtyChoiceRowAdded, perfqtyChoiceSetup, perfqtyChoiceControl, perfqtyRebuildChoices, perfqtyButtonName, perfqtyButtonContent */
const perfqtySettings = window.perfqtyEditor;
const perfqtyReserved = [
	'ceil',
	'floor',
	'round',
	'abs',
	'sqrt',
	'min',
	'max',
	'pi',
];

function perfqtyRows( group ) {
	return Array.from(
		document.querySelectorAll(
			'[data-perfqty-rows="' + group + '"] > tbody > tr'
		)
	);
}

// A field's id from its name: perfqty[inputs][0][key] is perfqty-f-inputs-0-key.
function perfqtyIdFromName( name ) {
	return (
		'perfqty-f-' +
		name
			.replace( /^perfqty\[/, '' )
			.replace( /\]$/, '' )
			.replace( /\]\[/g, '-' )
	);
}

function perfqtyFieldName( field ) {
	const match = /\]\[([a-z_]+)\]$/.exec( field.name );
	return match ? match[ 1 ] : '';
}

function perfqtyValue( field ) {
	if ( field.type !== 'checkbox' ) {
		return field.value;
	}
	return field.checked ? '1' : '0';
}

// One row as the form holds it: field name to text.
function perfqtyRowData( row ) {
	const data = {};
	row.querySelectorAll( '[name^="perfqty["]' ).forEach( ( field ) => {
		// The options table and the condition's boxes are read by editor-choice.js.
		if (
			! field.disabled &&
			/^perfqty\[[a-z]+\]\[\d+\]\[[a-z_]+\]$/.test( field.name )
		) {
			data[ perfqtyFieldName( field ) ] = perfqtyValue( field );
		}
	} );
	perfqtyChoiceExtra( row, data );
	return data;
}

function perfqtyIsBlank( data, blank ) {
	return Object.keys( blank ).every(
		( name ) => ( data[ name ] ?? '' ) === blank[ name ]
	);
}

/** The form in F1's shape; untouched blank rows are left out, as the save leaves them out. */
function perfqtyDefinition() {
	const definition = {
		waste: document.getElementById( 'perfqty-f-waste' )?.value ?? '',
		note: document.getElementById( 'perfqty-f-note' )?.value ?? '',
	};
	[ 'inputs', 'lines' ].forEach( ( group ) => {
		definition[ group ] = perfqtyRows( group )
			.map( perfqtyRowData )
			.filter(
				( data ) =>
					! perfqtyIsBlank( data, perfqtySettings.blank[ group ] )
			);
	} );
	return definition;
}

/* ---- Rows ---- */

// WooCommerce's product picker draws a select2 box with no name of its own: name it by its (screen-reader) label.
function perfqtyNamePickers( root ) {
	root.querySelectorAll( 'select.wc-product-search' ).forEach( ( select ) => {
		const label = root.querySelector( 'label[for="' + select.id + '"]' );
		const box = select.parentNode.querySelector(
			'.select2-selection__rendered'
		);
		if ( label && box ) {
			// Write only what changed: the observer below watches this table, so a rewrite would trigger itself forever.
			const text = label.textContent.replace(
				/\d+/,
				select.name.match( /\[(\d+)\]/ )[ 1 ] * 1 + 1
			);
			if ( label.textContent !== text ) {
				label.textContent = text;
			}
			label.id = select.id + '-label';
			box.setAttribute( 'aria-labelledby', label.id );
		}
	} );
}

function perfqtyRenumber( group ) {
	const singular = perfqtySettings.singular[ group ];
	perfqtyRows( group ).forEach( ( row, i ) => {
		row.querySelectorAll( '[name^="perfqty["]' ).forEach( ( field ) => {
			field.name = field.name.replace(
				/^(perfqty\[[a-z]+\])\[\d+\]/,
				'$1[' + i + ']'
			);
			if ( field.id ) {
				const id =
					perfqtyIdFromName( field.name ) +
					( field.dataset.perfqtyIdSuffix ?? '' );
				row.querySelectorAll( 'label[for="' + field.id + '"]' ).forEach(
					( label ) => ( label.htmlFor = id )
				);
				field.id = id;
			}
		} );
		perfqtyNamePickers( row );
		row.querySelectorAll( ':scope > td > [data-perfqty-action]' ).forEach(
			( button ) => {
				const text =
					perfqtySettings.labels[ button.dataset.perfqtyAction ];
				perfqtyButtonName(
					button,
					text
						.replace( '%1$s', singular )
						.replace( '%2$d', String( i + 1 ) )
				);
			}
		);
		// Not `disabled`: a disabled button would drop the focus of a row moved to an end.
		row.querySelector(
			':scope > td > [data-perfqty-action="up"]'
		).setAttribute( 'aria-disabled', String( i === 0 ) );
		row.querySelector(
			':scope > td > [data-perfqty-action="down"]'
		).setAttribute(
			'aria-disabled',
			String( i === perfqtyRows( group ).length - 1 )
		);
	} );
	const add = document.querySelector( '[data-perfqty-add="' + group + '"]' );
	add.disabled = perfqtyRows( group ).length >= perfqtySettings.caps[ group ];
}

function perfqtyButton( action, text ) {
	const button = document.createElement( 'button' );
	button.type = 'button';
	button.className = 'button';
	button.dataset.perfqtyAction = action;
	perfqtyButtonContent( button, text, text );
	return button;
}

function perfqtyAddButtons( row ) {
	const cell = document.createElement( 'td' );
	[ 'up', 'down', 'remove' ].forEach( ( action ) => {
		cell.appendChild(
			perfqtyButton( action, perfqtySettings.labels[ action + 'Text' ] )
		);
		cell.appendChild( document.createTextNode( ' ' ) );
	} );
	row.appendChild( cell );
}

function perfqtyChanged( group, focus ) {
	perfqtyRenumber( group );
	if ( focus ) {
		focus.focus();
	}
	if ( group === 'inputs' ) {
		perfqtyRebuildTestFields();
	}
}

function perfqtyMove( row, group, step ) {
	const sibling =
		step < 0 ? row.previousElementSibling : row.nextElementSibling;
	if ( ! sibling ) {
		return;
	}
	const action = step < 0 ? 'up' : 'down';
	row.parentNode.insertBefore(
		row,
		step < 0 ? sibling : sibling.nextSibling
	);
	perfqtyRenumber( group );
	row.querySelector( '[data-perfqty-action="' + action + '"]' ).focus();
	if ( group === 'inputs' ) {
		perfqtyRebuildTestFields();
	}
}

function perfqtyOnRowClick( event, group ) {
	const button = event.target.closest( '[data-perfqty-action]' );
	if ( ! button ) {
		return;
	}
	const row = button.closest( 'tr' );
	const action = button.dataset.perfqtyAction;
	if ( action === 'remove' ) {
		row.remove();
		perfqtyChanged(
			group,
			document.querySelector( '[data-perfqty-add="' + group + '"]' )
		);
	} else {
		perfqtyMove( row, group, action === 'up' ? -1 : 1 );
	}
}

function perfqtyBlankRow( template, group ) {
	const row = template.cloneNode( true );
	row.querySelectorAll( '[name^="perfqty["]' ).forEach( ( field ) => {
		const blank =
			perfqtySettings.blank[ group ][ perfqtyFieldName( field ) ];
		if ( field.type === 'checkbox' ) {
			field.checked = blank === '1';
		} else if ( field.classList.contains( 'wc-product-search' ) ) {
			field.textContent = '';
		} else if ( field.tagName === 'SELECT' ) {
			field.selectedIndex = 0;
		} else if ( blank !== undefined ) {
			field.value = blank;
		}
	} );
	row.querySelectorAll(
		'.select2, .select2-container, p.description, [data-perfqty-action]'
	).forEach( ( node ) => node.remove() );
	row.querySelectorAll( '[aria-invalid]' ).forEach( ( node ) =>
		node.removeAttribute( 'aria-invalid' )
	);
	return row;
}

function perfqtySetupRows( group ) {
	const table = document.querySelector(
		'[data-perfqty-rows="' + group + '"]'
	);
	const rows = perfqtyRows( group );
	const template = rows[ rows.length - 1 ].cloneNode( true );
	table.tHead.rows[ 0 ].appendChild(
		document.createElement( 'th' )
	).innerHTML =
		'<span class="screen-reader-text">' +
		perfqtySettings.labels.actions +
		'</span>';
	rows.forEach( perfqtyAddButtons );
	const add = document.createElement( 'button' );
	add.type = 'button';
	add.className = 'button';
	add.dataset.perfqtyAdd = group;
	add.textContent = perfqtySettings.labels[ group + 'Add' ];
	const scroll = document.createElement( 'div' );
	scroll.style.overflowX = 'auto';
	table.before( scroll );
	scroll.appendChild( table );
	scroll.after( add );
	add.addEventListener( 'click', () => {
		const row = perfqtyBlankRow( template, group );
		perfqtyAddButtons( row );
		table.tBodies[ 0 ].appendChild( row );
		perfqtyRenumber( group );
		perfqtyChoiceRowAdded( group, row );
		window.jQuery( document.body ).trigger( 'wc-enhanced-select-init' );
		perfqtyNamePickers( row );
		row.querySelector( 'input[type="text"], select' )?.focus();
		perfqtyRebuildTestFields();
	} );
	table.addEventListener( 'click', ( event ) =>
		perfqtyOnRowClick( event, group )
	);
	perfqtyRenumber( group );
	// WooCommerce's script draws the pickers, maybe after ours: name each box as it appears.
	new window.MutationObserver( () => perfqtyNamePickers( table ) ).observe(
		table,
		{ childList: true, subtree: true }
	);
	perfqtyNamePickers( table );
}

/* ---- Key suggestions ---- */

function perfqtySuggest( label, taken, reserved = perfqtyReserved ) {
	let key = label
		.toLowerCase()
		.replace( /[^a-z0-9]+/g, '_' )
		.replace( /^_+|_+$/g, '' );
	if ( /^[0-9]/.test( key ) ) {
		key = 'n_' + key;
	}
	key = key.slice( 0, 20 ).replace( /_+$/, '' );
	if ( ! key ) {
		return '';
	}
	let candidate = key;
	for (
		let n = 2;
		taken.includes( candidate ) || reserved.includes( candidate );
		n++
	) {
		const suffix = '_' + n;
		candidate = key.slice( 0, 20 - suffix.length ) + suffix;
	}
	return candidate;
}

function perfqtyOnLabelInput( event ) {
	const field = event.target;
	const row = field.closest( 'tr' );
	if (
		! row ||
		row.hasAttribute( 'data-perfqty-option-row' ) ||
		perfqtyFieldName( field ) !== 'label' ||
		! row.closest( '[data-perfqty-rows="inputs"]' )
	) {
		return;
	}
	const keyField = row.querySelector( '[name$="[key]"]' );
	if (
		keyField.value !== '' &&
		keyField.value !== keyField.dataset.perfqtySuggested
	) {
		return;
	}
	const taken = perfqtyRows( 'inputs' )
		.filter( ( other ) => other !== row )
		.map( ( other ) => other.querySelector( '[name$="[key]"]' ).value );
	keyField.value = perfqtySuggest( field.value, taken );
	keyField.dataset.perfqtySuggested = keyField.value;
	perfqtyRebuildTestFields();
}

/* ---- The test panel ---- */

const perfqtyPanel = {
	typed: {},
	units: {},
	ticked: [],
	fields: null,
	results: null,
};

// The test panel's unit switch for a number input with other units (F11).
function perfqtyUnitControl( data ) {
	const select = document.createElement( 'select' );
	select.dataset.unitKey = data.key;
	select.setAttribute(
		'aria-label',
		perfqtySettings.units.labels.unitFor.replace(
			'%s',
			data.label || data.key
		)
	);
	[ data.unit || '' ]
		.concat( data.units.map( ( u ) => u.unit ) )
		.forEach( ( name, n ) => select.add( new window.Option( name, n ) ) );
	select.value = perfqtyPanel.units[ data.key ] ?? '0';
	return select;
}

function perfqtyRebuildTestFields() {
	perfqtyRebuildChoices();
	if ( ! perfqtyPanel.fields ) {
		return;
	}
	perfqtyPanel.fields
		.querySelectorAll( '[data-key]' )
		.forEach(
			( input ) =>
				( perfqtyPanel.typed[ input.dataset.key ] = input.value )
		);
	perfqtyPanel.fields
		.querySelectorAll( '[data-unit-key]' )
		.forEach(
			( select ) =>
				( perfqtyPanel.units[ select.dataset.unitKey ] = select.value )
		);
	perfqtyPanel.fields.textContent = '';
	perfqtyRows( 'inputs' ).forEach( ( row, i ) => {
		const data = perfqtyRowData( row );
		if ( ! data.key ) {
			return;
		}
		const wrap = document.createElement( 'p' );
		const label = document.createElement( 'label' );
		const input =
			data.type === 'choice'
				? perfqtyChoiceControl( row, perfqtyPanel.typed[ data.key ] )
				: document.createElement( 'input' );
		if ( data.type !== 'choice' ) {
			input.type = 'text';
			input.inputMode = 'decimal';
		}
		input.id = 'perfqty-test-' + i;
		input.dataset.key = data.key;
		if ( data.type !== 'choice' ) {
			input.value = perfqtyPanel.typed[ data.key ] ?? '';
		}
		label.htmlFor = input.id;
		label.textContent =
			( data.label || data.key ) +
			( data.unit ? ' (' + data.unit + ')' : '' ) +
			' ';
		const error = document.createElement( 'span' );
		error.className = 'description';
		error.dataset.errorFor = data.key;
		error.style.color = '#b32d2e';
		wrap.append( label, input, ' ' );
		if ( data.type !== 'choice' && data.units ) {
			wrap.append( perfqtyUnitControl( data ), ' ' );
		}
		wrap.append( error );
		perfqtyPanel.fields.appendChild( wrap );
	} );
}

function perfqtyShowMessage( text, items ) {
	const results = perfqtyPanel.results;
	results.textContent = '';
	const p = document.createElement( 'p' );
	p.textContent = text;
	results.appendChild( p );
	if ( items ) {
		const ul = document.createElement( 'ul' );
		items.forEach( ( item ) =>
			ul.appendChild( document.createElement( 'li' ) ).append( item )
		);
		results.appendChild( ul );
	}
}

function perfqtyFieldLabel( path ) {
	const field = document.getElementById(
		'perfqty-f-' + path.replace( /\./g, '-' )
	);
	const label = field
		? document.querySelector( 'label[for="' + field.id + '"]' )
		: null;
	return label ? label.textContent.trim() + ': ' : '';
}

function perfqtyShowError( error ) {
	const labels = perfqtySettings.labels;
	const errors = error?.data?.errors ?? {};
	if ( error?.code === 'perfqty_bad_definition' ) {
		perfqtyShowMessage(
			labels.fixFirst,
			Object.keys( errors ).map(
				( path ) => perfqtyFieldLabel( path ) + errors[ path ]
			)
		);
	} else if ( error?.code === 'perfqty_bad_input' ) {
		perfqtyShowMessage( error.message );
		Object.keys( errors ).forEach( ( key ) => {
			const span = perfqtyPanel.fields.querySelector(
				'[data-error-for="' + key + '"]'
			);
			if ( span ) {
				span.textContent = errors[ key ];
			}
		} );
	} else if ( error?.code === 'perfqty_formula_failed' ) {
		perfqtyShowMessage(
			labels.inLine
				.replace( '%1$s', error.message )
				.replace( '%2$d', String( error.data.line ) )
		);
	} else {
		perfqtyShowMessage( labels.unreachable );
	}
}

function perfqtyRunTest() {
	const inputs = {};
	const units = {};
	perfqtyPanel.fields.querySelectorAll( '[data-key]' ).forEach( ( input ) => {
		inputs[ input.dataset.key ] = input.value;
		perfqtyPanel.typed[ input.dataset.key ] = input.value;
	} );
	perfqtyPanel.fields
		.querySelectorAll( '[data-unit-key]' )
		.forEach( ( select ) => {
			units[ select.dataset.unitKey ] = Number( select.value );
			perfqtyPanel.units[ select.dataset.unitKey ] = select.value;
		} );
	perfqtyPanel.fields
		.querySelectorAll( '[data-error-for]' )
		.forEach( ( span ) => ( span.textContent = '' ) );
	window.wp
		.apiFetch( {
			path: perfqtySettings.route,
			method: 'POST',
			data: {
				calculator: perfqtySettings.post,
				definition: perfqtyDefinition(),
				inputs,
				units,
				samples: perfqtyPanel.ticked,
			},
		} )
		.then( ( answer ) => {
			drawList(
				perfqtyPanel.results,
				answer,
				perfqtySettings.list,
				() => {
					perfqtyPanel.ticked = perfqtyTicked( perfqtyPanel.results );
					perfqtyRunTest();
				}
			);
			perfqtyPanel.ticked = perfqtyTicked( perfqtyPanel.results );
		} )
		.catch( perfqtyShowError );
}

function perfqtySetupPanel() {
	const panel = document.querySelector( '[data-perfqty-test-panel]' );
	const heading = document.createElement( 'h3' );
	heading.textContent = perfqtySettings.labels.testHeading;
	perfqtyPanel.fields = document.createElement( 'div' );
	const button = document.createElement( 'button' );
	button.type = 'button';
	button.className = 'button';
	button.textContent = perfqtySettings.labels.test;
	perfqtyPanel.results = document.createElement( 'div' );
	perfqtyPanel.results.setAttribute( 'aria-live', 'polite' );
	panel.append( heading, perfqtyPanel.fields, button, perfqtyPanel.results );
	button.addEventListener( 'click', perfqtyRunTest );
	perfqtyRebuildTestFields();
}

if (
	perfqtySettings &&
	document.querySelector( '[data-perfqty-rows="inputs"]' )
) {
	perfqtySetupRows( 'inputs' );
	perfqtySetupRows( 'lines' );
	perfqtyChoiceSetup();
	perfqtySetupPanel();
	document.addEventListener( 'input', perfqtyOnLabelInput );
	document.addEventListener( 'change', ( event ) => {
		if ( event.target.closest?.( '[data-perfqty-rows="inputs"]' ) ) {
			perfqtyRebuildTestFields();
		}
	} );
}
} )();
