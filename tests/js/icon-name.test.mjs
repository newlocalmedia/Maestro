/**
 * Unit tests for isIconName(): an icon registry name such as core-admin/pin
 * (#287). It mirrors Config::is_icon_name() (IconValidationTest on the PHP
 * side) and core's wp_is_valid_icon_name().
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { isIconName } = require( '../../assets/maestro-logic.js' );

test( 'registry names are recognised', () => {
	for ( const name of [ 'core-admin/pin', 'core/arrow-down', 'my_plugin/icon-2', 'a/b' ] ) {
		assert.equal( isIconName( name ), true, name );
	}
} );

test( 'other icon forms and malformed names are not', () => {
	for ( const icon of [
		'dashicons-admin-post', 'none', '', '/pin', 'core/', 'core/Pin', 'core/pin-',
		'-core/pin', 'core/admin/pin', 'core/pin.svg', 'https://x.test/a/b',
		'data:image/svg+xml;base64,PHN2Zy8+', 'core/' + 'a'.repeat( 200 ), null, undefined,
	] ) {
		assert.equal( isIconName( icon ), false, String( icon ) );
	}
} );
