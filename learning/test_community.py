from unittest.mock import patch

from django.contrib.auth.models import User
from django.core import mail
from django.core.cache import cache
from django.core.management import call_command
from django.test import TestCase
from django.urls import reverse

from .forms import RegisterForm
from .models import Category, Content, DirectMessage, Profile, TeacherPost


class CommunityTests(TestCase):
    @classmethod
    def setUpTestData(cls):
        call_command('bootstrap', verbosity=0)
        for name in ('first', 'second', 'third', 'student', 'unverified'):
            user = User.objects.create_user(name, email=name + '@example.org')
            Profile.objects.create(user=user, nickname=name, role='student' if name == 'student' else 'teacher',
                                   messaging_email='' if name == 'unverified' else user.email)
            setattr(cls, name, user)
        cls.url = reverse('conversation', args=[cls.second.pk])

    def setUp(self):
        cache.clear()
        self.addCleanup(cache.clear)

    def test_email_registration(self):
        data = dict(username='newone', first_name='Sara', last_name='Azad', role='teacher',
                    password1='Flower-36899!!', password2='Flower-36899!!')
        self.assertIn('email', RegisterForm(data).errors)
        response = self.client.post('/register/', dict(data, email='new@example.org'))
        self.assertEqual(response.status_code, 302)
        self.assertEqual(User.objects.get(username='newone').email, 'new@example.org')
        self.assertIn('email', RegisterForm(dict(data, username='pupil', role='student', grade=2)).errors)

    def test_old_teacher_login(self):
        self.first.email = ''
        self.first.set_password('Flower-36899!!')
        self.first.save()
        data = dict(username=self.first.username, password='Flower-36899!!')
        self.assertContains(self.client.post('/login/', data), 'ایمیل خود را وارد کنید')
        self.assertNotIn('_auth_user_id', self.client.session)
        self.assertEqual(self.client.post('/login/', dict(data, email='test@example.org')).status_code, 302)
        self.first.refresh_from_db()
        self.assertEqual(self.first.email, 'test@example.org')
        self.assertEqual(self.client.get(self.url).status_code, 403)

    def test_likes(self):
        post = TeacherPost.objects.create(author=self.first, title='test', body='text')
        url = reverse('like-experience', args=[post.pk])
        self.client.force_login(self.student)
        self.assertEqual(self.client.post(url, {'action':'like'}).status_code, 403)
        self.client.force_login(self.second)
        for _ in range(2):
            self.assertEqual(self.client.post(url, {'action':'like'}).status_code, 302)
        self.assertEqual(post.likes.count(), 1)
        self.assertContains(self.client.get(reverse('exchange')), '۱ پسند')
        self.client.post(url, {'action':'unlike'})
        self.assertFalse(post.likes.exists())
        post.status = 'disabled'
        post.save()
        self.assertEqual(self.client.post(url, {'action':'like'}).status_code, 404)

    def test_messages_and_privacy(self):
        self.client.force_login(self.first)
        self.assertRedirects(self.client.post(self.url, {'body':'private text'}), self.url)
        self.assertEqual(len(mail.outbox), 1)
        self.assertEqual(mail.outbox[0].to, [self.second.email])
        self.assertNotIn('private text', mail.outbox[0].body)
        self.client.force_login(self.third)
        self.assertNotContains(self.client.get(self.url), 'private text')
        self.client.force_login(self.second)
        response = self.client.get(reverse('inbox'))
        self.assertContains(response, '۱ پیام خوانده‌نشده')
        self.assertNotContains(response, self.first.email)
        response = self.client.get(reverse('conversation', args=[self.first.pk]))
        self.assertContains(response, 'private text')
        self.assertEqual(response['Cache-Control'], 'no-store')
        self.assertTrue(DirectMessage.objects.get().read)

    def test_contact_restrictions(self):
        for user in (self.student, self.unverified):
            self.client.force_login(user)
            self.assertEqual(self.client.post(self.url, {'body':'test'}).status_code, 403)
            self.client.force_login(self.first)
            url = reverse('conversation', args=[user.pk])
            self.assertEqual(self.client.post(url, {'body':'test'}).status_code, 404)
        self.assertFalse(DirectMessage.objects.exists())
        self.assertFalse(mail.outbox)

    @patch('learning.community.send_mail', side_effect=OSError)
    def test_delivery_failure(self, mocked):
        self.client.force_login(self.first)
        with self.assertLogs('learning.community', level='WARNING'):
            response = self.client.post(self.url, {'body':'message'}, follow=True)
        self.assertContains(response, 'ارسال اعلان ایمیلی ناموفق بود')
        self.assertEqual(DirectMessage.objects.count(), 1)

    def test_resource_comments(self):
        for kind in ['games', 'exercises']:
            item = Content.objects.create(author=self.first, slug=kind, kind=kind, title=kind,
                category=Category.objects.get(path='2/math/symmetry/games'), status='published')
            url = reverse('resource-comment', args=[kind])
            self.client.logout()
            self.assertContains(self.client.get(item.get_absolute_url()), 'id="comments"')
            self.assertEqual(self.client.post(url, {'body':'hidden'}).status_code, 302)
            self.client.force_login(self.student)
            self.client.post(url, {'body':'<b>comment</b>', 'status':'published'})
            comment = item.comments.get()
            self.assertEqual(comment.status, 'pending')
            self.client.logout()
            self.assertNotContains(self.client.get(item.get_absolute_url()), '&lt;b&gt;comment')
            comment.status = 'published'
            comment.save()
            self.assertContains(self.client.get(item.get_absolute_url()), '&lt;b&gt;comment')
            item.status = 'draft'
            item.save()
            self.client.force_login(self.student)
            self.assertEqual(self.client.post(url, {'body':'hidden'}).status_code, 404)
