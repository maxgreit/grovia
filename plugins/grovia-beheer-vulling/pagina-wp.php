<?php
/**
 * De pagina WooCommerce → Naar de beheerapp (GRO-148): tellen, versturen en de uitkomst in aantallen.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'woocommerce', 'Naar de beheerapp', 'Naar de beheerapp', 'manage_options', 'grovia-beheer-vulling', 'grovia_vul_toon_pagina' );
	},
	99
);

function grovia_vul_toon_pagina(): void {
	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	?>
	<div class="wrap">
		<h1>Bestellingen naar de beheerapp</h1>
		<p>Deze pagina leest de bestellingen van de laatste <?php echo (int) GROVIA_VUL_DAGEN_TERUG; ?> dagen en alle abonnementen van <strong><?php echo esc_html( $host ); ?></strong>. Er verandert niets aan bestellingen, klanten of betalingen.</p>
		<p><button type="button" class="button" id="gv-tellen">1. Tellen (verstuurt niets)</button></p>
		<p>
			<label for="gv-sleutel">Sleutel van deze site voor de beheerapp</label><br>
			<input type="password" id="gv-sleutel" class="regular-text" autocomplete="new-password">
			<button type="button" class="button button-primary" id="gv-versturen" disabled>2. Versturen</button><br>
			<span class="description">De sleutel wordt niet bewaard.</span>
		</p>
		<p id="gv-stand" role="status" aria-live="polite"></p>
		<table class="widefat striped" style="max-width:640px" hidden id="gv-uitkomst"><tbody></tbody></table>
	</div>
	<script>
	( function () {
		const ajax = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
		const nonce = <?php echo wp_json_encode( wp_create_nonce( GROVIA_VUL_NONCE ) ); ?>;
		const portie = <?php echo (int) GROVIA_VUL_PORTIE; ?>;
		const el = ( id ) => document.getElementById( id );
		const wacht = ( ms ) => new Promise( ( klaar ) => setTimeout( klaar, ms ) );
		const euro = ( cent ) => new Intl.NumberFormat( 'nl-NL', { style: 'currency', currency: 'EUR' } ).format( cent / 100 );

		async function vraag( actie, velden ) {
			const antwoord = await fetch( ajax, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams( { action: actie, _ajax_nonce: nonce, ...velden } ) } );
			const json = await antwoord.json().catch( () => null );
			if ( ! json || ! json.success ) {
				throw new Error( json && typeof json.data === 'string' ? json.data : 'HTTP ' + antwoord.status );
			}
			return json.data;
		}

		function toon( rijen ) {
			const body = el( 'gv-uitkomst' ).tBodies[ 0 ];
			body.replaceChildren( ...rijen.map( ( [ naam, waarde ] ) => {
				const rij = document.createElement( 'tr' );
				const kop = document.createElement( 'th' );
				const cel = document.createElement( 'td' );
				kop.scope = 'row';
				kop.textContent = naam;
				cel.textContent = waarde;
				rij.append( kop, cel );
				return rij;
			} ) );
			el( 'gv-uitkomst' ).hidden = false;
		}

		async function draai( modus ) {
			const sleutel = el( 'gv-sleutel' ).value.trim();
			const knoppen = [ el( 'gv-tellen' ), el( 'gv-versturen' ) ];
			knoppen.forEach( ( k ) => { k.disabled = true; } );
			const som = { orders: { opgenomen: 0, niet: 0 }, abonnementen: { opgenomen: 0, niet: 0 }, regels: 0, zonder: 0, btw: 0, maand: {}, nieuw: 0, bijgewerkt: 0, overgeslagen: 0, fouten: [] };
			let gelukt = false;
			let voor = '';
			let na = '';
			try {
				el( 'gv-stand' ).textContent = 'Nummers ophalen…';
				const nummers = await vraag( 'grovia_vul_nummers', {} );
				voor = nummers.gewijzigd;
				for ( const soort of [ 'orders', 'abonnementen' ] ) {
					for ( let i = 0; i < nummers[ soort ].length; i += portie ) {
						el( 'gv-stand' ).textContent = `${ modus === 'versturen' ? 'Versturen' : 'Tellen' }: ${ soort } ${ i } van ${ nummers[ soort ].length }…`;
						const deel = await vraag( 'grovia_vul_portie', { soort, modus, sleutel: modus === 'versturen' ? sleutel : '', nummers: nummers[ soort ].slice( i, i + portie ).join( ',' ) } );
						som[ soort ].opgenomen += deel.telling.opgenomen;
						som[ soort ].niet += deel.telling.niet_van_toepassing;
						som.regels += deel.telling.regels;
						som.zonder += deel.telling.regels_zonder_kind;
						som.btw += deel.btw_cent;
						Object.entries( deel.telling.per_maand ).forEach( ( [ m, cent ] ) => { som.maand[ m ] = ( som.maand[ m ] || 0 ) + cent; } );
						if ( deel.resultaat ) {
							[ 'nieuw', 'bijgewerkt', 'overgeslagen' ].forEach( ( s ) => { som[ s ] += deel.resultaat[ s ]; } );
							som.fouten.push( ...deel.resultaat.fouten.map( ( f ) => `#${ f.nummer }: ${ f.reden }` ) );
							if ( deel.resultaat.stop ) {
								throw new Error( deel.resultaat.stop );
							}
						}
						await wacht( 400 ); // geen stoot verzoeken achter elkaar: de firewall van de hosting en de site blijven rustig
					}
				}
				na = ( await vraag( 'grovia_vul_nummers', {} ) ).gewijzigd;
				gelukt = true;
				el( 'gv-stand' ).textContent = modus === 'versturen'
					? ( som.fouten.length ? `Klaar, maar ${ som.fouten.length } niet verwerkt.` : 'Klaar: alles is verstuurd.' )
					: 'Klaar met tellen. Er is niets verstuurd.';
			} catch ( fout ) {
				el( 'gv-stand' ).textContent = `Gestopt: ${ fout.message }. Opnieuw proberen kan; er komen geen dubbele rijen.`;
			}
			const rijen = [
				[ 'Losse bestellingen', som.orders.opgenomen ],
				[ 'Bestelregels', som.regels ],
				[ 'Bestelregels zonder kind', som.zonder ],
				[ 'Bestellingen die bij een abonnement horen of leeg zijn', som.orders.niet ],
				[ 'Abonnementen', som.abonnementen.opgenomen ],
				[ 'Abonnementen overgeslagen (geen Grovia-product of kind)', som.abonnementen.niet ],
				...Object.keys( som.maand ).sort().map( ( m ) => [ `Betaald in ${ m }`, euro( som.maand[ m ] ) ] ),
				[ 'Btw die los op de bestellingen staat (hoort € 0 te zijn)', euro( som.btw ) ],
			];
			if ( modus === 'versturen' ) {
				rijen.push( [ 'Nieuw in de beheerapp', som.nieuw ], [ 'Bijgewerkt in de beheerapp', som.bijgewerkt ], [ 'Beheerapp had al een nieuwere stand', som.overgeslagen ], [ 'Niet verwerkt', som.fouten.join( '; ' ) || 'geen' ] );
			}
			rijen.push( [ 'Laatst gewijzigde bestelling vooraf', voor || 'onbekend' ], [ 'Laatst gewijzigde bestelling achteraf', na || 'onbekend' ] );
			toon( rijen );
			el( 'gv-tellen' ).disabled = false;
			el( 'gv-versturen' ).disabled = ! ( gelukt || modus === 'versturen' );
		}

		el( 'gv-tellen' ).addEventListener( 'click', () => draai( 'tellen' ) );
		el( 'gv-versturen' ).addEventListener( 'click', () => {
			if ( ! el( 'gv-sleutel' ).value.trim() ) {
				el( 'gv-stand' ).textContent = 'Vul eerst de sleutel in.';
				el( 'gv-sleutel' ).focus();
				return;
			}
			draai( 'versturen' );
		} );
	}() );
	</script>
	<?php
}
