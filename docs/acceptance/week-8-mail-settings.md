# قبول التنفيذ — إعدادات البريد الإلكتروني

> آخر مزامنة: **FRD V01.14** (2026-12-02) · طلب صاحب المنتج (مش في الـFRD) · شغّل `php artisan test` الأول (لازم كله أخضر) ثم `php artisan migrate:fresh --seed`.

الحساب: `admin@gcm.test` (كلمة السر `password`). البنود 2–6 محتاجة صندوق بريد حقيقي، وكلمة مروره بيكتبها صاحبه بنفسه.

---

### 1. كارت إعدادات البريد لمدير النظام بس
- **FRD:** إضافة بطلب صاحب المنتج
- **الدور:** مدير النظام · مدخل البيانات · المراقب · السائق · حسابات العميل والمتعهد
- **الخطوات:** افتح **General Settings** بحساب مدير النظام وانزل لكارت "E-mail settings". بعدها افتح `/app/settings` بأي حساب تاني.
- **المتوقع:** مدير النظام شايف كارت "E-mail settings" وتحته كارت "Test the e-mail settings". أي دور تاني ياخد 403 على الصفحة وعلى `GET/PATCH /api/v1/settings/mail` و`POST /api/v1/settings/mail/test`.
- **يغطيه آليًا:** `Settings/MailSettingsTest::test_only_the_system_admin_reads_saves_or_tests` و`test_the_page_shows_the_card_to_the_system_admin_only`
- **النتيجة:** ⬜

### 2. التعبئة السريعة وأي مزود بريد
- **FRD:** إضافة بطلب صاحب المنتج
- **الدور:** مدير النظام
- **الخطوات:** من "Mail provider (quick fill)" جرّب Hostinger ثم Google ثم Zoho. بعدها امسح اسم الخادم واكتب اسم خادم تاني.
- **المتوقع:** كل اختيار بيملا الخادم والمنفذ والتشفير بس، ويظهر تحته تنبيه قصير خاص بالمزود. اسم المستخدم وكلمة المرور مابيتغيّروش. لما تكتب خادم تاني الاختيار بيرجع "Other provider".
- **يغطيه آليًا:** يدوي
- **النتيجة:** ⬜

### 3. اختبار الإعدادات قبل الحفظ
- **FRD:** إضافة بطلب صاحب المنتج
- **الدور:** مدير النظام
- **الخطوات:** اكتب بيانات صندوق بريد صحيحة من غير ما تحفظ، واكتب بريدك في "Send the test e-mail to" واضغط "Send test e-mail".
- **المتوقع:** رسالة "The test e-mail was sent" والرسالة بتوصل لبريدك باسم المرسل اللي كتبته. تحتها "Last test" فيه النتيجة والوقت والمستلم، ومكتوب إنها مش عن الإعدادات المستخدمة الآن (لأنك لسه ماحفظتش).
- **يغطيه آليًا:** `Settings/MailSettingsTest::test_a_test_e_mail_goes_out_at_once_with_the_typed_settings_before_saving`
- **النتيجة:** ⬜

### 4. رسالة واضحة لكل خطأ
- **FRD:** إضافة بطلب صاحب المنتج
- **الدور:** مدير النظام
- **الخطوات:** اختبر كل مرة بخطأ واحد: كلمة مرور غلط، اسم خادم مش موجود، المنفذ 465 مع STARTTLS، بريد مرسل مختلف عن الصندوق. كرّر بالعربي.
- **المتوقع:** لكل خطأ جملة مفهومة بلغة الواجهة (بيانات الدخول، الخادم غير موجود، التشفير، المرسل مرفوض). مفيش كلمة مرور ولا كلام تقني من الخادم في أي رسالة.
- **يغطيه آليًا:** `Settings/MailSettingsTest::test_each_failure_has_its_own_reason` و`test_a_server_that_is_not_found_and_one_that_does_not_answer` و`test_every_reason_has_an_arabic_sentence`
- **النتيجة:** ⬜

### 5. الحفظ وكلمة المرور المحفوظة
- **FRD:** إضافة بطلب صاحب المنتج
- **الدور:** مدير النظام
- **الخطوات:** احفظ الإعدادات واعمل تحديث للصفحة. غيّر اسم المرسل بس واحفظ وخانة كلمة المرور فاضية. بعدها غيّر اسم الخادم وخانة كلمة المرور فاضية واحفظ.
- **المتوقع:** بعد التحديث خانة كلمة المرور فاضية ومكتوب إن فيه كلمة مرور محفوظة. تغيير اسم المرسل بيتحفظ وكلمة المرور بتفضل. تغيير الخادم بيترفض ويطلب كتابة كلمة المرور من جديد.
- **يغطيه آليًا:** `Settings/MailSettingsTest::test_the_password_is_kept_encrypted_and_never_given_back` و`test_a_blank_password_keeps_the_saved_one` و`test_changing_the_server_needs_the_password_again_saved_or_tested`
- **النتيجة:** ⬜

### 6. كل رسائل النظام بتخرج من الصندوق المحفوظ
- **FRD:** إضافة بطلب صاحب المنتج
- **الدور:** مدير النظام
- **الخطوات:** والإعدادات محفوظة: اطلب رمز التحقق من أي إجراء على رحلة، واضغط "Remind the client" على رحلة بانتظار اعتماد العميل، واستخدم "Forgot Password" من صفحة الدخول.
- **المتوقع:** الرسائل الثلاثة بتوصل من بريد واسم المرسل المحفوظين.
- **يغطيه آليًا:** `Settings/MailSettingsTest::test_the_verification_code_goes_through_the_tenants_mailbox` و`test_the_password_reset_link_uses_the_tenant_of_the_account` و`test_saving_puts_the_mailbox_in_use_and_the_api_cannot_take_it_out` و`Reports/SustainabilityReportApiTest::test_the_monthly_email_goes_out_through_the_tenants_own_mailbox`
- **النتيجة:** ⬜

### 7. عناوين الشبكة الداخلية مرفوضة
- **FRD:** إضافة أمنية
- **الدور:** مدير النظام (بيئة غير local)
- **الخطوات:** اكتب `127.0.0.1` أو `192.168.1.1` في اسم الخادم واحفظ، ثم اختبر.
- **المتوقع:** مرفوض في الحالتين برسالة إن العنوان يتبع شبكة داخلية. والمنافذ المتاحة 25 و465 و587 و2525 بس.
- **يغطيه آليًا:** `Settings/MailSettingsTest::test_an_internal_server_is_refused_outside_a_developers_machine` و`test_bad_fields_are_refused_on_save_and_on_test`
- **النتيجة:** ⬜

### 8. إعدادات شركة ماتظهرش ولا تُستخدم لشركة تانية
- **FRD:** عزل بيانات الشركات
- **الدور:** مدير نظام شركتين مختلفتين
- **الخطوات:** احفظ إعدادات بريد لشركة، وافتح الصفحة بحساب مدير نظام شركة تانية.
- **المتوقع:** الشركة التانية شايفة الخانات فاضية، ورسائلها مابتخرجش من صندوق الأولى.
- **يغطيه آليًا:** `Settings/MailSettingsTest::test_two_tenants_in_one_process_never_mix` و`test_one_tenant_cannot_read_or_change_another_tenants_settings`
- **النتيجة:** ⬜
