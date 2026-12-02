const mcpCopyButton = document.getElementById( 'itc-copy-mcp-url' );
const mcpUrl = document.getElementById( 'itc-ability-url' );
const mcpCopyStatus = document.getElementById( 'itc-copy-mcp-status' );

if ( mcpCopyButton && mcpUrl && mcpCopyStatus ) {
	mcpCopyButton.hidden = false;
	mcpCopyButton.addEventListener( 'click', async () => {
		try {
			await navigator.clipboard.writeText( mcpUrl.value );
			mcpCopyStatus.textContent = mcpCopyStatus.dataset.copied;
		} catch {
			mcpUrl.focus();
			mcpUrl.select();
			mcpCopyStatus.textContent = mcpCopyStatus.dataset.failed;
		}
	} );
}

function setupRoleControls() {
	document.querySelectorAll( '[data-actions]' ).forEach( ( card ) => {
		const levels = JSON.parse( card.dataset.actions );
		card.querySelectorAll( 'select' ).forEach( ( select, index ) => {
			const summary = document.createElement( 'p' );
			summary.className = 'description';
			summary.id = card.getAttribute( 'aria-labelledby' ) + '-actions-' + index;
			select.setAttribute( 'aria-describedby', summary.id );
			select.after( summary );
			const choice = select.closest( '[data-itc-mcp-filter-item]' )?.querySelector( 'input' );
			const update = () => {
				const actions = levels[ select.value ] ?? JSON.parse( select.dataset.custom || '[]' );
				summary.textContent = actions.length ? actions.join( ' · ' ) : card.dataset.none;
				summary.hidden = Boolean( choice && ! choice.checked );
			};
			select.addEventListener( 'change', update );
			choice?.addEventListener( 'change', update );
			update();
		} );
	} );
	// Roles: filter the list of roles that can be given access.
	document.querySelectorAll( '[data-itc-mcp-filter]' ).forEach( ( input ) => {
		const list = input.closest( 'details' )?.querySelector( '[data-itc-mcp-filter-list]' );
		if ( ! list ) {
			return;
		}
		input.hidden = false;
		input.addEventListener( 'input', () => {
			const query = input.value.trim().toLowerCase();
			list.querySelectorAll( '[data-itc-mcp-filter-item]' ).forEach( ( item ) => {
				item.hidden = '' !== query && ! item.querySelector( 'label' ).textContent.toLowerCase().includes( query );
			} );
			list.querySelectorAll( 'details' ).forEach( ( group ) => {
				group.open = '' !== query;
			} );
		} );
	} );

	// Roles: ask for the extra confirmation only once a large role is ticked.
	const largeConfirm = document.querySelector( '[data-itc-mcp-large]' );
	const largeRoles = document.querySelectorAll( '[data-itc-mcp-large-role]' );
	if ( largeConfirm ) {
		const update = () => {
			largeConfirm.hidden = ! [ ...largeRoles ].some( ( box ) => box.checked );
			largeConfirm.querySelector( 'input' ).required = ! largeConfirm.hidden;
		};
		largeRoles.forEach( ( box ) => box.addEventListener( 'change', update ) );
		update();
	}


	document.querySelectorAll( '[data-itc-mcp-filter-item]' ).forEach( ( item ) => {
		const box = item.querySelector( 'input' );
		const select = item.querySelector( 'select' );
		const update = () => { select.hidden = select.disabled = ! box.checked; };
		box.addEventListener( 'change', update );
		update();
	} );
}
setupRoleControls();

document.addEventListener( 'submit', async ( event ) => {
	const form = event.target;
	if ( ! form.matches( '[data-role-settings]' ) ) return;
	event.preventDefault();
	if ( form.inert ) return;
	const status = form.querySelector( '[data-save-status]' );
	const data = new FormData( form );
	const openCards = Array.from( form.querySelectorAll( '.itc-mcp-role-card' ), card => card.querySelector( '.itc-mcp-add' )?.open );
	const scroll = window.scrollY;
	form.inert = true;
	try {
		const response = await fetch( form.action, { method: 'POST', body: data } );
		const url = new URL( response.url );
		if ( ! response.ok || url.searchParams.get( 'saved' ) !== '1' ) throw new Error();
		const html = new DOMParser().parseFromString( await response.text(), 'text/html' );
		const updated = html.querySelector( '[data-role-settings]' );
		if ( ! updated ) throw new Error();
		form.replaceWith( updated );
		setupRoleControls();
		updated.querySelectorAll( '.itc-mcp-role-card' ).forEach( ( card, index ) => {
			const disclosure = card.querySelector( '.itc-mcp-add' );
			if ( disclosure ) disclosure.open = Boolean( openCards[ index ] );
		} );
		const saved = updated.querySelector( '[data-save-status]' );
		saved.textContent = saved.dataset.saved;
		updated.querySelector( '[type=submit]' ).focus( { preventScroll: true } );
		window.scrollTo( 0, scroll );
	} catch {
		form.inert = false;
		status.textContent = form.dataset.error;
		form.querySelector( '[type=submit]' ).focus( { preventScroll: true } );
	}
} );
