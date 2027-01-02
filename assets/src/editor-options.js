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
