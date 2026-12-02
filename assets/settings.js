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

document.addEventListener( 'submit', async ( event ) => {
	const form = event.target;
	if ( ! form.matches( '[data-role-settings]' ) ) return;
	event.preventDefault();
	if ( form.inert ) return;
	const status = form.querySelector( '[data-save-status]' );
	const data = new FormData( form );
	const scroll = window.scrollY;
	form.inert = true;
	try {
		const response = await fetch( form.getAttribute( 'action' ), { method: 'POST', body: data } );
		const url = new URL( response.url );
		if ( ! response.ok || url.searchParams.get( 'saved' ) !== '1' ) throw new Error();
		const html = new DOMParser().parseFromString( await response.text(), 'text/html' );
		const updated = html.querySelector( '[data-role-settings]' );
		if ( ! updated ) throw new Error();
		const expanded = new Set( Array.from( form.querySelectorAll( 'details[data-group][open]' ), group => group.dataset.group ) );
		updated.querySelectorAll( 'details[data-group]' ).forEach( group => {
			group.open = expanded.has( group.dataset.group );
		} );
		form.replaceWith( updated );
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
