<?php
/**
 * registry/submit: submit a package by the URL of its git repository (policy registry/submit). The repository is
 * read at once for its name; the crawl, the dist builds and the checks run in the queue. Private packages and
 * credentials are for administrators (registry/admin).
 */

$http = eZHTTPTool::instance();
$user = eZUser::currentUser();
$isAdmin = expPackageRegistry::can( 'admin' );
$error = '';
$url = '';
if ( $http->hasPostVariable( 'SubmitButton' ) )
{
    $url = trim( (string) $http->postVariable( 'RepositoryURL', '' ) );
    if ( class_exists( 'ezxFormToken' ) && !ezxFormToken::validate() )
        $error = ezpI18n::tr( 'extension/exp_package_registry', 'The form has expired; send it again.' );
    else
    {
        try
        {
            $package = expPackageRegistry::submit( $url, $user->id(), array(
                'visibility' => $isAdmin && $http->postVariable( 'Visibility', '' ) === 'private' ? 'private' : 'public',
                'credential' => $isAdmin ? (string) $http->postVariable( 'Credential', '' ) : '',
                'admin' => $isAdmin,
            ) );
            return $Params['Module']->redirectTo( '/' . $package->url() );
        }
        catch ( expPackageRegistryException $e )
        {
            $error = $e->getMessage();
        }
    }
}
$tpl = eZTemplate::factory();
$tpl->setVariable( 'error', $error );
$tpl->setVariable( 'url', $url );
$tpl->setVariable( 'is_admin', $isAdmin );
$Result = array();
$Result['content'] = $tpl->fetch( 'design:registry/submit.tpl' );
$Result['path'] = array( array( 'url' => 'registry/list', 'text' => expPackageRegistry::name() ),
                         array( 'url' => false, 'text' => ezpI18n::tr( 'extension/exp_package_registry', 'Submit a package' ) ) );
