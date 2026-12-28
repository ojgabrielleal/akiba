<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class ProfileController extends Controller
{
    public function render(Request $request): Response|HttpResponse
    {
        $oauth = Inertia::getShared('oauth');

        $isAuthenticated = (bool) ($oauth['authenticated'] ?? false);
        $canOpenProfile = (bool) (
            ($oauth['is_oauth'] ?? false)
            || (($oauth['is_member'] ?? false) && ($oauth['can_view_profile'] ?? false) && ($oauth['can_update_profile'] ?? false))
        );

        if (! $isAuthenticated) {
            return redirect()->route('auth.continue', [
                'reason' => 'default',
                'redirect' => '/perfil',
            ]);
        }

        if (! $canOpenProfile) {
            return redirect()->route('home');
        }

        if (($oauth['is_member'] ?? false) && ! empty($oauth['profile']['uuid'])) {
            return redirect()->to('/panel/profile/' . $oauth['profile']['uuid']);
        }

        return Inertia::render('public/Profile');
    }
}
