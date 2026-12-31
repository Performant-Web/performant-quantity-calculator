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
