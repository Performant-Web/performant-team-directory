import { wpCli } from './debug-log';

// WP-CLI counts and values from the site under test, the source of truth the accuracy spec
// compares the screens with (QUALITY §9). Arguments are the spec's own constants, never test input.
const TYPE = 'perfteam_member';
const TAX = 'perfteam_dept';

/** Every member, whatever its status. */
export function memberCount(): number {
	return Number( wpCli( `post list --post_type=${ TYPE } --post_status=any --format=count` ).trim() || 0 );
}

/**
 * Published members that are not password-protected, in one department ('' for all). A WP_Query run
 * by WP-CLI: the taxonomy has no query variable, so `wp post list` cannot filter by it.
 */
export function visibleCount( department = '' ): number {
	const tax = department ? `"tax_query" => array( array( "taxonomy" => "${ TAX }", "field" => "slug", "terms" => "${ department }" ) ), ` : '';
	const query = `( new WP_Query( array( "post_type" => "${ TYPE }", "post_status" => "publish", "has_password" => false, ${ tax }"posts_per_page" => 1, "fields" => "ids" ) ) )`;
	return Number( wpCli( `eval 'echo ${ query }->found_posts;'` ).trim() || 0 );
}

/** The ids of every member, whatever its status. */
export function memberIds(): number[] {
	return wpCli( `post list --post_type=${ TYPE } --post_status=any --format=ids` ).trim().split( /\s+/ ).filter( Boolean ).map( Number );
}

/** Create a member and return its id. `args` is extra `wp post create` flags. */
export function createMember( title: string, args = '' ): number {
	return Number( wpCli( `post create --post_type=${ TYPE } --post_status=publish --post_title='${ title }' ${ args } --porcelain` ).trim() );
}

/** Create `count` published members without a department, in one WP-CLI run. */
export function createBulkMembers( count: number ): void {
	wpCli( `eval 'for ( $i = 1; $i <= ${ count }; $i++ ) { wp_insert_post( array( "post_type" => "${ TYPE }", "post_status" => "publish", "post_title" => "Bulk member " . $i ) ); }'` );
}

export function deleteMembers( ids: number[] ): void {
	if ( ids.length ) {
		wpCli( `post delete ${ ids.join( ' ' ) } --force` );
	}
}

export function setDepartments( id: number, slugs: string[] ): void {
	wpCli( `post term set ${ id } ${ TAX } ${ slugs.join( ' ' ) }` );
}

/** Create a department and return its slug. */
export function createDepartment( name: string ): string {
	wpCli( `term create ${ TAX } '${ name }'` );
	return name.toLowerCase();
}

export function deleteDepartments( slugs: string[] ): void {
	for ( const slug of slugs ) {
		wpCli( `term delete ${ TAX } $(wp term get ${ TAX } ${ slug } --by=slug --field=term_id) ` );
	}
}

export function departmentExists( slug: string ): boolean {
	return wpCli( `term list ${ TAX } --slug=${ slug } --format=count` ).trim() !== '0';
}

export function departmentNames( id: number ): string[] {
	return wpCli( `post term list ${ id } ${ TAX } --field=name` ).split( '\n' ).map( ( s ) => s.trim() ).filter( Boolean );
}

export function postMeta( id: number, key: string ): string {
	return wpCli( `post meta get ${ id } ${ key }` ).trim();
}

export function setPostMeta( id: number, key: string, value: string ): void {
	wpCli( `post meta update ${ id } ${ key } '${ value }'` );
}

export function menuOrder( id: number ): string {
	return wpCli( `post get ${ id } --field=menu_order` ).trim();
}
