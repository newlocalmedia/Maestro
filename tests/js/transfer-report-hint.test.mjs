/**
 * Unit tests for transferReportHint(): the note under the import report that
 * says the on-screen list was cut off and points to the full download.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { transferReportHint } = require( '../../assets/maestro-logic.js' );

const TEMPLATE = 'Showing the first %1$d of %2$d entries. Download the full report to see them all.';

test( 'transferReportHint: a report longer than the list names both counts', () => {
	assert.equal(
		transferReportHint( TEMPLATE, 50, 60 ),
		'Showing the first 50 of 60 entries. Download the full report to see them all.'
	);
} );

test( 'transferReportHint: a report that fits the list needs no hint', () => {
	assert.equal( transferReportHint( TEMPLATE, 50, 50 ), '' );
	assert.equal( transferReportHint( TEMPLATE, 50, 3 ), '' );
	assert.equal( transferReportHint( TEMPLATE, 50, 0 ), '' );
} );

test( 'transferReportHint: translators may reorder the placeholders', () => {
	assert.equal( transferReportHint( '%2$d entries; first %1$d shown.', 50, 75 ), '75 entries; first 50 shown.' );
} );

test( 'transferReportHint: a missing template gives no hint rather than placeholders', () => {
	assert.equal( transferReportHint( undefined, 50, 60 ), '' );
	assert.equal( transferReportHint( '', 50, 60 ), '' );
} );
