<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use Majidi\Core\Database;

$adminEmail = (string) getenv('SEED_ADMIN_EMAIL');
$adminPassword = (string) getenv('SEED_ADMIN_PASSWORD');
if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL) || strlen($adminPassword) < 12) {
    throw new RuntimeException('Set SEED_ADMIN_EMAIL and SEED_ADMIN_PASSWORD (at least 12 characters).');
}
$now = now();

function firstId(string $table, string $column, string $value): ?int
{
    $row = Database::fetch("SELECT id FROM {$table} WHERE {$column} = ?", [$value]);
    return $row ? (int) $row['id'] : null;
}

if (!firstId('users', 'email', $adminEmail)) {
    Database::execute('INSERT INTO users (name,email,phone,password_hash,role,status,email_verified_at,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?)', ['حسن مجیدی', $adminEmail, '09033652764', password_hash($adminPassword, PASSWORD_DEFAULT), 'super_admin', 'active', $now, $now, $now]);
}
$adminId = firstId('users', 'email', $adminEmail);

$productCategories = ['فارسی اول ابتدایی','فارسی دوم ابتدایی','ریاضی اول ابتدایی','ریاضی دوم ابتدایی','نگارش','علوم تجربی','آزمون و ارزشیابی','طرح درس','کاربرگ آموزشی','بازی آموزشی','مهارت‌های زندگی','بسته‌های آموزشی معلمان','دوره‌های آموزشی'];
foreach ($productCategories as $index => $name) {
    if (!firstId('product_categories', 'slug', slugify($name))) {
        Database::execute('INSERT INTO product_categories (name,slug,sort_order,status) VALUES (?,?,?,?)', [$name, slugify($name), $index + 1, 'active']);
    }
}

$teacherCategory = firstId('product_categories', 'slug', slugify('بسته‌های آموزشی معلمان'));
if (!firstId('products', 'slug', 'jozve-hoosh-masnooei-moaleman')) {
    Database::execute('INSERT INTO products (category_id,name,slug,short_description,description_html,product_type,grade,subject,educational_goals,audience,file_format,price_rial,cover_path,status,published_at,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [
        $teacherCategory,
        'جزوه کاربردی هوش مصنوعی برای معلمان',
        'jozve-hoosh-masnooei-moaleman',
        'چکیده کاربردی مطالب کارگاه‌های هوش مصنوعی برای استفاده روزمره معلمان.',
        '<p>این جزوه، چکیده منظم و قابل استفاده از مطالب آموزش‌داده‌شده در کارگاه‌های چند ماه اخیر است و به معلمان کمک می‌کند ابزارهای هوش مصنوعی را آگاهانه و عملی در طراحی آموزش به کار بگیرند.</p><h2>مناسب برای چه کسانی است؟</h2><ul><li>معلمان دبستان</li><li>مدرسان و تولیدکنندگان محتوای آموزشی</li><li>علاقه‌مندان به کاربرد هوش مصنوعی در آموزش</li></ul>',
        'download', 'معلمان', 'فناوری آموزشی', 'آشنایی عملی با ابزارهای هوش مصنوعی و کاربرد مسئولانه آن‌ها در تدریس', 'معلمان و مدرسان', 'PDF', 300000, null, 'published', $now, $now, $now
    ]);
}
$productId = firstId('products', 'slug', 'jozve-hoosh-masnooei-moaleman');
if ($productId && !Database::fetch('SELECT id FROM product_files WHERE product_id = ?', [$productId])) {
    $path = BASE_PATH . '/storage/private/products/ai-handout.pdf';
    Database::execute('INSERT INTO product_files (product_id,label,private_path,mime_type,file_size,created_at) VALUES (?,?,?,?,?,?)', [$productId, 'جزوه هوش مصنوعی.pdf', 'ai-handout.pdf', 'application/pdf', is_file($path) ? filesize($path) : 0, $now]);
}

if (!firstId('content_categories', 'slug', 'amoozesh')) {
    Database::execute('INSERT INTO content_categories (name,slug,description,status) VALUES (?,?,?,?)', ['آموزش', 'amoozesh', 'راهنماهای کاربردی برای یادگیری و تدریس', 'active']);
}
$contentCategory = firstId('content_categories', 'slug', 'amoozesh');
if ($adminId && !firstId('posts', 'slug', 'khosh-amadid-majidischool')) {
    Database::execute('INSERT INTO posts (author_id,category_id,title,slug,excerpt,content_html,status,published_at,seo_title,seo_description,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', [
        $adminId, $contentCategory, 'به مدرسه مجازی مجیدی خوش آمدید', 'khosh-amadid-majidischool',
        'اینجا آموزش دبستان، تمرین تعاملی و ابزارهای کاربردی برای معلمان در یک مسیر روشن کنار هم قرار می‌گیرند.',
        '<h2>هدف مدرسه مجازی مجیدی</h2><p>هدف ما این است که یادگیری برای کودک ساده، تصویری و قابل تجربه باشد و معلم و خانواده ابزارهای آماده و قابل اعتماد در اختیار داشته باشند.</p><h2>چه محتوایی پیدا می‌کنید؟</h2><p>ویدئوهای آموزشی رایگان، تمرین‌های تعاملی، مقاله‌های آموزشی و فایل‌های دیجیتال قابل دانلود.</p>',
        'published', $now, 'به مدرسه مجازی مجیدی خوش آمدید', 'معرفی مسیر آموزش، تمرین و محتوای دیجیتال مدرسه مجازی مجیدی.', $now, $now
    ]);
}

$games = [
    ['عصر ایران','age-of-persia','بازی راهبردی تاریخی و مأموریت‌های ایران.','عمومی','تاریخ','age-of-persia/index.html'],
    ['تمرین‌های تعاملی فارسی اول ابتدایی','tamrin-farsi-aval','مجموعه تمرین‌های شنیداری، تصویری و بازی‌محور برای فارسی پایه اول.','پایه اول','فارسی','tamrin-farsi-aval/index.html'],
    ['بانک تمرینات همکاران','bank-tamrin-hamkaran','تمرین‌های تعاملی طراحی‌شده توسط همکاران برای پایه‌ها و درس‌های گوناگون.','پایه‌های دبستان','چنددرس','bank-tamrin-hamkaran/index.html'],
];
foreach ($games as [$title,$slug,$description,$grade,$subject,$entry]) {
    if (!firstId('games', 'slug', $slug)) {
        Database::execute('INSERT INTO games (title,slug,description,grade,subject,entry_path,access_type,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)', [$title,$slug,$description,$grade,$subject,$entry,'free','published',$now,$now]);
    }
}

$settings = [
    'brand_name' => 'مدرسه مجازی مجیدی', 'phone' => '09033652764',
    'telegram' => 'https://t.me/majidischool', 'bale' => 'https://ble.ir/majidischool',
    'instagram' => 'https://www.instagram.com/hassanmajidi05/', 'refund_policy' => 'نیازمند تأیید نهایی مالک پیش از انتشار عمومی',
];
foreach ($settings as $key => $value) {
    $existing = Database::fetch('SELECT setting_key FROM settings WHERE setting_key = ?', [$key]);
    if (!$existing) Database::execute('INSERT INTO settings (setting_key,setting_value,is_secret,updated_at) VALUES (?,?,0,?)', [$key,$value,$now]);
}

echo "Seed complete. Admin: {$adminEmail}\n";
