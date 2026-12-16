from django.contrib import admin
from .models import (Profile,Curriculum,Category,Content,ContentVersion,Reaction,ActivitySession,ActivityDay,ActivityRule,QuizAttempt,Report,AuditLog)

@admin.register(Content)
class ContentAdmin(admin.ModelAdmin):
    list_display = ['title','kind','status','author','version','updated_at']
    list_filter = ['status','kind']
    search_fields = ['title','description']
    readonly_fields = ['id','package_id','entrypoint','thumbnail','version','views','body','quiz']
    def has_add_permission(self,request): return False

@admin.register(Category)
class CategoryAdmin(admin.ModelAdmin):
    list_display = ['title','kind','path','curriculum']
    list_filter = ['kind','grade','curriculum']
    search_fields = ['title','path']

@admin.register(ActivitySession)
class ActivityAdmin(admin.ModelAdmin):
    list_display = ['user','content','active_seconds','valid_at']
    readonly_fields = ['id','user','content','started_at','last_heartbeat','active_seconds','scrolled','valid_at']
    def has_add_permission(self,request): return False

from .models import ResourceComment


@admin.register(Profile)
class ProfileAdmin(admin.ModelAdmin):
    list_display = ['nickname', 'user', 'role']
    search_fields = ['nickname', 'user__username']
    list_filter = ['role']


@admin.register(ResourceComment)
class ResourceCommentAdmin(admin.ModelAdmin):
    list_display = ['content', 'author', 'created', 'status']
    list_filter = ['status']
    readonly_fields = ['content', 'author', 'created', 'body']

    def has_add_permission(self, request):
        return False


for model in [Curriculum,ContentVersion,Reaction,ActivityDay,ActivityRule,QuizAttempt,Report,AuditLog]:
    admin.site.register(model)
admin.site.site_header = 'روشنا | مدیریت پلتفرم'
