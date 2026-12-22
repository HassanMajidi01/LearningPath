from django.conf import settings
from .models import Category

def site(request):
    return {'grade_categories': Category.objects.filter(kind='grade'), 'site_origin': settings.SITE_ORIGIN, 'contacts': settings.PUBLIC_CONTACTS}
