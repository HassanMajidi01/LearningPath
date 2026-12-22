from unittest.mock import patch
from urllib.parse import parse_qs, urlsplit

from django.contrib.auth.models import User
from django.core.cache import cache
from django.test import TestCase, override_settings

from .google_auth import google_client
from .models import Profile


@override_settings(GOOGLE_CLIENT_ID='example', GOOGLE_CLIENT_SECRET='test-only')
class GoogleTests(TestCase):
    def setUp(self):
        cache.clear()

    def callback(self, subject='1234'):
        with patch('learning.google_auth.google_client') as client:
            client.return_value.authorize_access_token.return_value = {
                'id_token': 'mock', 'userinfo': {'sub': subject},
            }
            return self.client.get('/login/google/callback/?code=mock&state=mock')

    def test_forms_and_redirect(self):
        for path in ['/login/', '/register/']:
            page = self.client.get(path)
            self.assertNotContains(page, 'name="email"')
            self.assertContains(page, 'href="/login/google/"')
        provider = google_client()
        provider.server_metadata['authorization_endpoint'] = 'https://accounts.google.com/o/oauth2/v2/auth'
        with patch('learning.google_auth.google_client', return_value=provider), patch.object(
            provider, 'load_server_metadata', return_value=provider.server_metadata
        ):
            response = self.client.get('/login/google/')
        params = parse_qs(urlsplit(response.url).query)
        self.assertEqual(params['scope'], ['openid'])
        self.assertEqual(params['code_challenge_method'], ['S256'])
        for name in ['nonce', 'state', 'code_challenge']:
            self.assertTrue(params[name])

    @override_settings(GOOGLE_CLIENT_SECRET='')
    def test_disabled(self):
        self.assertContains(self.client.get('/register/'), 'google-status')
        self.assertRedirects(self.client.get('/login/google/'), '/login/')

    def test_invalid_state(self):
        self.assertRedirects(self.client.get('/login/google/callback/?code=x&state=wrong'), '/login/')
        self.assertNotIn('google_pending', self.client.session)

    def test_google_roles_and_returning_login(self):
        for role in ['teacher', 'student']:
            self.assertRedirects(self.callback(role), '/login/google/complete/')
            data = {'action': 'create', 'role': role}
            if role == 'student':
                self.assertEqual(self.client.post('/login/google/complete/', data).status_code, 200)
                data['grade'] = 12
            self.assertRedirects(self.client.post('/login/google/complete/', data), '/dashboard/')
            profile = Profile.objects.get(google_sub=role)
            self.assertEqual(profile.role, role)
            self.assertFalse(profile.user.has_usable_password())
            self.client.logout()
            self.assertRedirects(self.callback(role), '/dashboard/')
            self.assertEqual(self.client.session['_auth_user_id'], str(profile.user_id))
            self.client.logout()

    def test_link_requires_password_and_cannot_replace_identity(self):
        user = User.objects.create_user('old', password='test-password')
        profile = Profile.objects.create(user=user, role='student', nickname='old')
        self.callback()
        data = {'action': 'link', 'username': 'old', 'password': 'wrong'}
        self.assertEqual(self.client.post('/login/google/complete/', data).status_code, 200)
        profile.refresh_from_db()
        self.assertIsNone(profile.google_sub)
        data['password'] = 'test-password'
        self.assertRedirects(self.client.post('/login/google/complete/', data), '/dashboard/')
        self.client.logout()
        self.callback('5678')
        self.assertRedirects(self.client.post('/login/google/complete/', data), '/login/')
        profile.refresh_from_db()
        self.assertEqual(profile.google_sub, '1234')
