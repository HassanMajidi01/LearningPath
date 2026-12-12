from django import template
register=template.Library()

@register.filter
def fa(value):
    return str(value).translate(str.maketrans('0123456789','۰۱۲۳۴۵۶۷۸۹'))

@register.filter
def get_item(value,key):
    return value.get(key,'')

@register.filter
def is_ancestor(node,category):
    return bool(category and (category.path==node.path or category.path.startswith(node.path+'/')))
