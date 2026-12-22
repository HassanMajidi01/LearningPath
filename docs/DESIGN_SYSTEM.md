# سیستم طراحی فراسو

تصویر اصلی در `static/earth.webp` با ابزار داخلی ImageGen ساخته و برای وب فشرده شده است.

<details>
<summary>متن درخواست ساخت تصویر</summary>

Create a single polished 3D holographic illustration for a Persian educational website. Landscape 4:3. A large perfectly spherical luminous electric blue glass Earth with bright cyan continents, delicate latitude longitude grid, tilted elliptical glowing orbital light trail, hovering above an open glowing blue book with layered translucent pages and a violet edge. Rays of turquoise light project upward from its spine. Float a small glass atom top left, purple chemistry flask bottom left, yellow pencil top right and blue set square lower right. A few tiny star glints. Centered balanced composition, fills frame with all objects fully visible. Pure solid black background fading to pure black at all edges for screen blending. No text, letters, UI, borders or watermark.

</details>

صفحهٔ اصلی با کرهٔ نورانی بالای کتاب، جست‌وجو و انتخاب دوازده پایه آغاز می‌شود. هدر و کنترل‌ها شیشه‌ای هستند. کره، کتاب و ابزارهای علمی از یک تصویر مشترک با سه برش CSS ساخته می‌شوند. در حالت کاهش حرکت، پارالکس و شناوری غیرفعال‌اند.

حالت پیش‌فرض تیره است. در `static/app.css` رنگ زمینه #040e24، سطح متن #0c2042، متن #eafaff و رنگ اصلی #62e6ff است. انتخاب ذخیره‌شدهٔ کاربر اولویت دارد. font وزیرمتن با فایل محلی و مجوز OFL، fallback تاهوما. عنوان برجسته، متن مطالعه ۱۷px، متن معمول ۱۵px و line-height نزدیک ۲. اندازه‌های کوچک فقط برای اطلاعات فرعی‌اند؛ ارزیابی اندازه و کنتراست همهٔ حالت‌ها باقی است.

فاصله اصلی ۲۴px و مقیاس ۸، ۱۲، ۱۶، ۲۴، ۳۲. شعاع کارت ۲۲ تا ۲۴px، دکمه‌های گرد. Glass برای هدر، ابزار، فرم و کارت آمار؛ درس‌نامه روی paper خوانا. خطا نزدیک فیلد، پیام موفقیت با role=status. کارت، جدول، فرم، وضعیت خالی، پیام، breadcrumb و پنل مشترک‌اند.

موبایل زیر ۶۵۰px: هدر کوچک، نوار پایین چهارمقصدی، کارت تک‌ستونی، سایدبار بازشونده، فرم تک‌ستونی. تبلت زیر ۹۵۰px. reduced-motion و fallback بدون blur وجود دارد. ممیزی WCAG 2.2 AA هنوز انجام نشده؛ ادعای انطباق نکنید.
