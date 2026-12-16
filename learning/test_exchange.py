from django.contrib.auth.models import User
from django.core.cache import cache
from django.test import TestCase
from django.urls import reverse

from .models import Profile, TeacherPost


class ExchangeTests(TestCase):
    def setUp(self):
        cache.clear()
        self.addCleanup(cache.clear)
        self.a, self.b, self.student = [
            User.objects.create_user(name) for name in ('a', 'b', 'student')]
        for user in (self.a, self.b, self.student):
            Profile.objects.create(user=user, nickname=user.username,
                                   role='student' if user == self.student else 'teacher')
        self.staff = User.objects.create_user('staff', is_staff=True)
        self.feed = reverse('exchange')
        self.review = reverse('review-exchange')
        self.data = {'title': 'first topic', 'body': '<script>alert(1)</script>'}

    def disable(self, post):
        self.client.force_login(self.staff)
        self.assertContains(self.client.get(self.review), 'value="%s"' % post.pk)
        response = self.client.post(self.review, {'post': post.pk, 'action': 'disabled'})
        self.assertRedirects(response, self.review)
        post.refresh_from_db()
        self.assertEqual(post.status, 'disabled')

    def test_access_and_validation(self):
        self.assertEqual(self.client.get(self.feed).status_code, 302)
        self.client.force_login(self.student)
        for path in [self.feed, self.review, self.feed + '1/']:
            self.assertEqual(self.client.get(path).status_code, 403)
            self.assertEqual(self.client.post(path, self.data).status_code, 403)
        self.client.force_login(self.a)
        self.assertContains(self.client.get('/dashboard/'), self.feed)
        self.assertContains(self.client.get('/teachers/'), self.feed)
        self.assertEqual(self.client.post(self.review, {'action': 'disabled'}).status_code, 403)
        for body in ['   ', 'x'*4001]:
            response = self.client.post(self.feed, {'title': 'a', 'body': body})
            self.assertTrue(response.context['form'].errors)
        self.assertFalse(TeacherPost.objects.exists())

    def test_instant_discussion(self):
        self.client.force_login(self.a)
        self.assertRedirects(self.client.post(self.feed, self.data), self.feed)
        post = TeacherPost.objects.get()
        self.assertEqual(post.status, 'published')
        url = reverse('discussion', args=[post.pk])
        self.client.force_login(self.b)
        self.assertContains(self.client.get(self.feed), post.title)
        response = self.client.get(url)
        self.assertContains(response, '&lt;script&gt;')
        self.assertEqual(response['Cache-Control'], 'no-store')
        self.assertRedirects(self.client.post(url, {'body': 'new reply', 'author': self.a.pk}), url)
        reply = post.comments.get()
        self.assertEqual(reply.author, self.b)
        self.client.force_login(self.a)
        self.assertContains(self.client.get(url), reply.body)
        self.assertContains(self.client.get(self.feed), '۱ نظر')
        self.assertEqual(self.client.get(reverse('discussion', args=[reply.pk])).status_code, 404)
        self.disable(post)
        for user in (self.a, self.b):
            self.client.force_login(user)
            self.assertEqual(self.client.get(url).status_code, 404)
            self.assertEqual(self.client.post(url, self.data).status_code, 404)

    def test_disable_reply(self):
        post = TeacherPost.objects.create(author=self.a, **self.data)
        reply = TeacherPost.objects.create(author=self.b, thread=post, body='removed reply')
        self.disable(reply)
        self.client.force_login(self.b)
        self.assertNotContains(self.client.get(reverse('discussion', args=[post.pk])), reply.body)
        self.assertContains(self.client.get(self.feed), '۰ نظر')
