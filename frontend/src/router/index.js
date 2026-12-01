import { nextTick } from 'vue';
import { ownerPortalHead } from '@/utils/ownerPortalApp';
import { createRouter, createWebHistory } from "vue-router";
import { canAccessPage, landingPage, readStoredJson } from "@/utils/accessControl";
import { useAuthStore } from "@/store/modules/auth";
import AppLayout from "@/layout/AppLayout.vue";

const router = createRouter({
     history: createWebHistory(import.meta.env.BASE_URL),
     routes: [
          {
               path: "/app",
               component: AppLayout,
               beforeEnter: (to, from, next) => {
                    return next();
               },
               meta: { requiresAuth: true },
               children: [
                    { path:'/super-admin/attendance', name:'attendance-platform', component:()=>import('@/views/attendance/PlatformAttendance.vue'), meta:{title:'إتاحة نظام الحضور | Digital Lab'} },
                    { path: '/super-admin/owners', name: 'owner-accounts', component: () => import('@/views/super-admin/owners.vue'), meta: { title: 'حسابات المالكين | Digital Lab' } },
                    { path: '/access-denied', name: 'access-denied', component: () => import('@/views/errors/AccessDenied.vue'), meta: { title: 'صلاحيات الوصول | Digital Lab' } },
                    {path: "/printer-settings", name: "printer-settings", component: () => import("@/views/lab-settings/LocalPrinterSettings.vue"), meta: {title: "الطابعات لهذا الجهاز | Digital Lab"}},
                    {
                         path: "/super-admin",
                         name: "super-admin-dashboard",
                         component: () => import("@/views/super-admin/dashboard.vue"),
                         meta: { title: "Super Admin | Digital Lab", description: "لوحة المدير العام - Super Admin Dashboard" },
                    },
                    {
                         path: "/super-admin/labs",
                         name: "super-admin-labs",
                         component: () => import("@/views/super-admin/labs.vue"),
                         meta: { title: "Lab Management | Digital Lab", description: "إدارة المختبرات - Lab Management" },
                    },
                    {
                         path: "/super-admin/subscriptions",
                         name: "super-admin-subscriptions",
                         component: () => import("@/views/super-admin/subscriptions.vue"),
                         meta: { title: "Subscriptions | Digital Lab", description: "الاشتراكات - Subscriptions" },
                    },
                    {
                         path: "/super-admin/activity-log",
                         name: "super-admin-activity-log",
                         component: () => import("@/views/super-admin/activity-log.vue"),
                         meta: { title: "System Activity Log | Digital Lab", description: "سجل نشاط النظام - System Activity Log" },
                    },
                    {
                         path: "/super-admin/patients",
                         name: "super-admin-patients",
                         component: () => import("@/views/super-admin/patients.vue"),
                         meta: { title: "Patients | Digital Lab", description: "المرضى - Patients Management" },
                    },
                    {
                         path: "/super-admin/copy-data",
                         name: "super-admin-copy-data",
                         component: () => import("@/views/super-admin/copy-data.vue"),
                         meta: { title: "Copy Lab Data | Digital Lab", description: "نسخ بيانات المختبر - Copy lab data between labs" },
                    },
                    {
                         path: "/patients",
                         name: "patients",
                         component: () => import("@/views/patients/index.vue"),
                         meta: { title: "Patients | Digital Lab", description: "إدارة المرضى - Patient management" },
                    },
                    {
                         path: "/patients/work-register",
                         name: "work-register",
                         component: () => import("@/views/patients/work-register.vue"),
                         meta: { title: "سجل العمل | Digital Lab", description: "سجل زيارات المختبر اليومي" },
                    },
                    {
                         path: "/users",
                         name: "users",
                         component: () => import("@/views/users/index.vue"),
                         meta: { title: "Users | Digital Lab", description: "إدارة المستخدمين - User management" },
                    },
                    {
                         path: "/roles",
                         name: "roles",
                         component: () => import("@/views/roles/index.vue"),
                         meta: { title: "Roles | Digital Lab", description: "إدارة الأدوار - Role management" },
                    },
                    {
                         path: "/activityLogger",
                         name: "activityLogger",
                         component: () => import("@/views/activityLogger/index.vue"),
                         meta: { title: "Activity Log | Digital Lab", description: "سجل النشاط - Activity log" },
                    },
                    {
                         path: "/test-groups",
                         name: "test-groups",
                         component: () => import("@/views/test-groups/index.vue"),
                         meta: { title: "Test Groups | Digital Lab", description: "مجموعات الفحوصات - Test groups" },
                    },
                    {
                         path: "/tests",
                         name: "tests",
                         component: () => import("@/views/tests/index.vue"),
                         meta: { title: "Tests | Digital Lab", description: "إدارة الفحوصات - Test management" },
                    },
                    {
                         path: "/samples",
                         name: "samples",
                         component: () => import("@/views/samples/index.vue"),
                         meta: { title: "Samples | Digital Lab", description: "إدارة العينات - Sample management" },
                    },
                    {
                         path: "/test-questions",
                         name: "test-questions",
                         component: () => import("@/views/test-questions/index.vue"),
                         meta: { title: "Test Questions | Digital Lab", description: "أسئلة الفحوصات - Test questions" },
                    },
                    {
                         path: "/categories",
                         name: "categories",
                         component: () => import("@/views/categories/index.vue"),
                         meta: { title: "Categories | Digital Lab", description: "إدارة التصنيفات - Category management" },
                    },
                    {
                         path: "/referrals",
                         name: "referrals",
                         component: () => import("@/views/referrals/index.vue"),
                         meta: { title: "Referrals | Digital Lab", description: "إدارة الإحالات - Referral management" },
                    },
                    {
                         path: "/packages",
                         name: "packages",
                         component: () => import("@/views/packages/index.vue"),
                         meta: { title: "Packages | Digital Lab", description: "إدارة الباقات - Package management" },
                    },
                    {
                         path: "/cultures",
                         name: "cultures",
                         component: () => import("@/views/cultures/index.vue"),
                         meta: { title: "Cultures | Digital Lab", description: "إدارة الزراعات - Culture management" },
                    },
                    {
                         path: "/Antibiotics",
                         name: "Antibiotics",
                         component: () => import("@/views/Antibiotics/index.vue"),
                         meta: { title: "Antibiotics | Digital Lab", description: "إدارة المضادات الحيوية - Antibiotics" },
                    },
                    {
                         path: "/priceList",
                         name: "priceList",
                         component: () => import("@/views/pricelist/index.vue"),
                         meta: { title: "Price List | Digital Lab", description: "قائمة الأسعار - Price list" },
                    },
                    {
                         path: "/paymentMethods",
                         name: "paymentMethods",
                         component: () => import("@/views/paymentMethods/index.vue"),
                         meta: { title: "Payment Methods | Digital Lab", description: "طرق الدفع - Payment methods" },
                    },
                    {
                         path: "/invoices",
                         name: "invoices",
                         component: () => import("@/views/invoices/index.vue"),
                         meta: { title: "Invoices | Digital Lab", description: "إدارة الفواتير - Invoice management" },
                    },
                    {
                         path: "/invoices/create",
                         name: "invoices-create",
                         component: () => import("@/views/invoices/form.vue"),
                         meta: { title: "Create Invoice | Digital Lab", description: "إنشاء فاتورة جديدة" },
                    },
                    {
                         path: "/invoices/:id/edit",
                         name: "invoices-edit",
                         component: () => import("@/views/invoices/form.vue"),
                         meta: { title: "Edit Invoice | Digital Lab", description: "تعديل الفاتورة" },
                    },
                    {
                         path: "/medical_reports",
                         name: "medical_reports",
                         component: () => import("@/views/medical_reports/index.vue"),
                         meta: { title: "Medical Reports | Digital Lab", description: "التقارير الطبية - Medical reports" },
                    },
                    {
                         path: "/medical_reports/update-result/:id",
                         name: "update-result",
                         component: () => import("@/views/medical_reports/update-result.vue"),
                         meta: { title: "Update Result | Digital Lab", description: "تحديث النتيجة" },
                    },
                    {
                         path: "/lab-settings",
                         name: "lab-settings",
                         component: () => import("@/views/lab-settings/index.vue"),
                         meta: { title: "Lab Settings | Digital Lab", description: "إعدادات المختبر" },
                    },
                    {
                         path: "/promo-codes",
                         name: "promo-codes",
                         component: () => import("@/views/promo-codes/index.vue"),
                         meta: { title: "Promo Codes | Digital Lab", description: "إدارة أكواد الخصم - Promo codes management" },
                    },
                    {
                         path: "/doctors",
                         name: "doctors",
                         component: () => import("@/views/doctors/index.vue"),
                         meta: { title: "Doctors | Digital Lab", description: "إدارة الأطباء وطلبات الحجز - Doctors and booking requests" },
                    },
                    {
                         path: "/inventory",
                         name: "inventory",
                         component: () => import("@/views/inventory/index.vue"),
                         meta: { title: "Inventory | Digital Lab", description: "إدارة مخزون المختبر وتتبع الكِتّات" },
                    },
                    {
                         path: "/devices",
                         name: "devices",
                         component: () => import("@/views/devices/index.vue"),
                         meta: { title: "Devices | Digital Lab", description: "إدارة الأجهزة - Device management" },
                    },
                    {
                         path: "/contracts",
                         name: "contracts",
                         component: () => import("@/views/contracts/index.vue"),
                         meta: { title: "Contracts | Digital Lab", description: "إدارة العقود - Contract management" },
                    },
                    {
                         path: "/reports",
                         name: "reports",
                         component: () => import("@/views/reports/index.vue"),
                         meta: { title: "Reports | Digital Lab", description: "التقارير والإحصائيات - Reports" },
                    },
                    {
                         path: "/accounting-reports",
                         name: "accounting-reports",
                         component: () => import("@/views/accounting-reports/index.vue"),
                         meta: { title: "Accounting Reports | Digital Lab", description: "التقارير المحاسبية - Accounting reports" },
                    },
                    {
                         path: "/dashboard",
                         name: "dashboard",
                         component: () => import("@/views/dashboard/index.vue"),
                         meta: { title: "Dashboard | Digital Lab", description: "لوحة التحكم - Dashboard" },
                    },
                    {
                         path: "profile",
                         name: "profile",
                         component: () => import("@/views/profile/index.vue"),
                         meta: { title: "Profile | Digital Lab", description: "الملف الشخصي - Profile" },
                    },
               ],
          },
          { path:'/employee-portal/login', name:'employee-login', component:()=>import('@/views/attendance/EmployeeLogin.vue'), meta:{title:'دخول موظف البصمة | Digital Lab'} },
          { path:'/employee-portal/', name:'employee-attendance', component:()=>import('@/views/attendance/EmployeePortal.vue'), meta:{requiresAuth:true,title:'بوابة الموظف | Digital Lab'} },
          { path:'/attendance', name:'attendance-admin', component:()=>import('@/views/attendance/AttendanceAdmin.vue'), meta:{requiresAuth:true,title:'الحضور والانصراف | Digital Lab'} },
          {
               path: '/owner-portal/:section(overview|invoices|analyses|results|referrals|activity|changes|team|subscriptions|notifications|attendance|app)?',
               name: 'owner-portal',
               component: () => import('@/views/owner-portal/index.vue'),
               meta: { requiresAuth: true, title: 'بوابة المالك | Digital Lab' },
          },
          {
               path: "/referral-portal",
               component: () => import("@/layout/ReferralPortalLayout.vue"),
               meta: { requiresAuth: true },
               children: [
                    {
                         path: "",
                         name: "referral-portal-home",
                         component: () => import("@/views/referral-portal/index.vue"),
                         meta: { title: "بوابة الإحالة | Digital Lab", description: "العينات المرسلة للمختبر الرئيسي" },
                    },
                    {
                         path: "new",
                         name: "referral-portal-new",
                         component: () => import("@/views/referral-portal/new-sample.vue"),
                         meta: { title: "عينة جديدة | Digital Lab", description: "إرسال عينة جديدة للمختبر الرئيسي" },
                    },
                    {
                         path: "profile",
                         name: "referral-portal-profile",
                         component: () => import("@/views/referral-portal/profile.vue"),
                         meta: { title: "هوية المختبر | Digital Lab", description: "شعار واسم المختبر المحيل" },
                    },
                    {
                         path: "financial-report",
                         name: "referral-portal-financial-report",
                         component: () => import("@/views/referral-portal/financial-report.vue"),
                         meta: { title: "التقرير المالي | بوابة الإحالة", description: "مطالبات المختبرات والدفعات والفواتير" },
                    },
                    {
                         path: "reports/:patientId",
                         name: "referral-portal-report",
                         component: () => import("@/views/medical_reports/componentes/print_Result.vue"),
                         meta: { title: "التقرير الطبي | بوابة الإحالة" },
                    },
                    {
                         path: ":id",
                         name: "referral-portal-sample",
                         component: () => import("@/views/referral-portal/sample-detail.vue"),
                         meta: { title: "تفاصيل العينة | Digital Lab", description: "حالة العينة ونتيجتها" },
                    },
               ],
          },
          {
               path: "/doctor-portal",
               component: () => import("@/layout/DoctorPortalLayout.vue"),
               meta: { requiresAuth: true },
               children: [
                    {
                         path: "",
                         name: "doctor-portal-home",
                         component: () => import("@/views/doctor-portal/index.vue"),
                         meta: { title: "بوابة الطبيب | Digital Lab" },
                    },
                    {
                         path: "patients/:id",
                         name: "doctor-portal-patient",
                         component: () => import("@/views/doctor-portal/patient-results.vue"),
                         meta: { title: "نتائج المريض | بوابة الطبيب" },
                    },
                    {
                         path: "clinic",
                         name: "doctor-portal-clinic",
                         component: () => import("@/views/doctor-portal/clinic.vue"),
                         meta: { title: "إدارة العيادة والدور | بوابة الطبيب" },
                    },
                    {
                         path: "clinic/visits/:id",
                         name: "doctor-portal-clinic-visit",
                         component: () => import("@/views/doctor-portal/clinic-visit.vue"),
                         meta: { title: "الكشفية الطبية | بوابة الطبيب" },
                    },
               ],
          },
          {
               path: "/result/:patientId",
               name: "result",
               component: () => import("@/views/medical_reports/componentes/print_Result.vue"),
               meta: {
                    title: "Lab Results | Digital Lab - نتائج التحاليل - ئەنجامی تاقیکردنەوە",
                    description: "عرض نتائج التحاليل المخبرية - View laboratory test results - بینینی ئەنجامەکانی تاقیکردنەوەی تاقیگە",
               },
          },
          {
               path: "/referral-report/:patientId",
               name: "referral-shared-report",
               component: () => import("@/views/medical_reports/componentes/print_Result.vue"),
               meta: { title: "التقرير الطبي | مختبر الإحالة" },
          },
          {
               path: "/invoice/:invoiceId",
               name: "invoice",
               component: () => import("@/views/invoices/componentes/print_invoice.vue"),
               meta: {
                    title: "Invoice | Digital Lab - الفاتورة - پسوولە",
                    description: "عرض تفاصيل الفاتورة - View invoice details - بینینی وردەکاریەکانی پسوولە",
               },
          },
          {
               path: "/portal/:token",
               name: "patient-portal",
               component: () => import("@/views/portal/PatientPortal.vue"),
               meta: {
                    title: "بوابة المريض | Digital Lab",
                    description: "نتائجك الطبية ونقاط الولاء - Your lab results and loyalty points",
               },
          },
          {
               path: "/medical-reports/:patientId",
               name: "medical-reports",
               component: () => import("@/views/medical_reports/index.vue"),
               meta: {
                    requiresAuth: false,
                    title: "Medical Reports | Digital Lab - التقارير الطبية - ڕاپۆرتەکانی پزیشکی",
                    description: "عرض التقارير الطبية للمريض - View patient medical reports - بینینی ڕاپۆرتەکانی پزیشکی نەخۆش",
               },
          },
          {
               path: "/",
               name: "welcome",
               component: import.meta.env.VITE_DEMO_MODE ? () => import("@/demo/DemoWelcome.vue") : () => import("@/views/welcome/index.vue"),
               meta: {
                    title: "Digital Lab | المختبر الرقمي | لابی دیجیتاڵ - سیستەمی بەڕێوەبردنی تاقیگە",
                    description:
                         "Digital Lab - نظام إدارة المختبرات الطبية الرقمي. Medical Laboratory Management System. لابی دیجیتاڵ - سیستەمی بەڕێوەبردنی تاقیگەی پزیشکی.",
               },
          },
          {
               path: "/login",
               alias: "/owner-portal/login",
               name: "login",
               component: import.meta.env.VITE_DEMO_MODE ? () => import("@/demo/DemoWelcome.vue") : () => import("@/views/auth/login.vue"),
               meta: {
                    title: "Sign In | Digital Lab - تسجيل الدخول - چوونەژوورەوە",
                    description: "تسجيل الدخول إلى نظام المختبر الرقمي - Sign in to Digital Lab - چوونەژوورەوە بۆ لابی دیجیتاڵ",
               },
          },
          {
               path: "/register",
               name: "register",
               component: import.meta.env.VITE_DEMO_MODE ? () => import("@/demo/DemoWelcome.vue") : () => import("@/views/auth/register.vue"),
               meta: {
                    title: "Register | Digital Lab - إنشاء حساب - تۆمارکردن",
                    description: "إنشاء حساب جديد في نظام المختبر الرقمي - Create a new Digital Lab account - دروستکردنی هەژمارێکی نوێ لە لابی دیجیتاڵ",
               },
          },
          {
               path: "/logout",
               name: "logout",
               beforeEnter: async (to, from, next) => {
                    if (readStoredJson('user')?.owner_portal_only) { await useAuthStore().logout(); next(false); return; }
                    let lang = localStorage.getItem("locale") ? localStorage.getItem("locale") : "ar";
                    const localPrinters = localStorage.getItem("digital-lab-print-v1");
                    localStorage.clear();
                    localStorage.setItem("locale", lang);
                    if (localPrinters) localStorage.setItem("digital-lab-print-v1", localPrinters);
                    next("/");
               },
               meta: { requiresAuth: true },
          },
          // Error pages
          {
               path: "/error/400",
               name: "error-400",
               component: () => import("@/views/errors/400.vue"),
               meta: { requiresAuth: false, title: "Bad Request | Digital Lab" },
          },
          {
               path: "/error/401",
               name: "error-401",
               component: () => import("@/views/errors/401.vue"),
               meta: { requiresAuth: false, title: "Unauthorized | Digital Lab" },
          },
          {
               path: "/error/403",
               name: "error-403",
               component: () => import("@/views/errors/403.vue"),
               meta: { requiresAuth: false, title: "Forbidden | Digital Lab" },
          },
          {
               path: "/error/404",
               name: "error-404",
               component: () => import("@/views/errors/404.vue"),
               meta: { requiresAuth: false, title: "Not Found | Digital Lab" },
          },
          {
               path: "/error/500",
               name: "error-500",
               component: () => import("@/views/errors/500.vue"),
               meta: { requiresAuth: false, title: "Server Error | Digital Lab" },
          },
          {
               path: "/error/503",
               name: "error-503",
               component: () => import("@/views/errors/503.vue"),
               meta: { requiresAuth: false, title: "Service Unavailable | Digital Lab" },
          },
          // Catch all - 404
          {
               path: "/:catchAll(.*)",
               name: "notfound",
               component: () => import("@/views/errors/404.vue"),
               meta: { title: "Not Found | Digital Lab" },
          },
     ],
});

// Navigation guard to check if user is authenticated
router.beforeEach(async (to) => {
     const authenticated = Boolean(localStorage.getItem('token'));
     const requiresAuth = to.matched.some(record => record.meta.requiresAuth);
     const login = to.path.startsWith('/owner-portal') ? { path:'/owner-portal/login', query:{ redirect:to.fullPath } } : to.path.startsWith('/employee-portal') ? '/employee-portal/login' : '/login';
     if (requiresAuth && !authenticated) return login;
     if (!authenticated) return true;
     const auth = useAuthStore();
     if (requiresAuth && to.path !== '/logout') {
          try { await auth.refreshAccess(); }
          catch (error) {
               if (!localStorage.getItem('token')) return login;
               // Do not grant a protected route when session refresh failed.
               if (to.path !== '/access-denied') return '/access-denied';
          }
     }
     const user = readStoredJson('user');
     const home = landingPage(user, auth.rolePermissions);
     if (import.meta.env.VITE_DEMO_MODE && to.name === 'welcome') return true;
     if (to.name === 'welcome' || to.name === 'login' || to.name === 'employee-login' || to.path === '/app') return home;
     if (requiresAuth && !canAccessPage(to.path, user, auth.rolePermissions)) {
          return user?.is_referral_partner || user?.owner_portal_only || user?.attendance_portal_only ? home : '/access-denied';
     }
     return true;
});

// Update document title and meta tags after each navigation
router.afterEach((to) => {
     const employeePage = /^\/employee-portal(?:\/|$)/.test(to.path);
     // Release before another portal claims its tags; acquire after old views unmount.
     if (!employeePage) window.employeePortalHead?.(false);
     ownerPortalHead(to.path.startsWith('/owner-portal'));
     if (employeePage) nextTick(() => {
          if (/^\/employee-portal(?:\/|$)/.test(router.currentRoute.value.path)) window.employeePortalHead?.(true);
     });
     const defaultTitle = "Digital Lab | المختبر الرقمي";
     const defaultDescription =
          "Digital Lab - نظام إدارة المختبرات الطبية الرقمي. Medical Laboratory Management System.";

     // Update page title
     document.title = to.meta.title || defaultTitle;

     // Update meta description
     const descMeta = document.querySelector('meta[name="description"]');
     if (descMeta) {
          descMeta.setAttribute("content", to.meta.description || defaultDescription);
     }

     // Update canonical URL
     const canonical = document.querySelector('link[rel="canonical"]');
     if (canonical) {
          canonical.setAttribute("href", window.location.origin + to.path);
     }

     // Update OG URL
     const ogUrl = document.querySelector('meta[property="og:url"]');
     if (ogUrl) {
          ogUrl.setAttribute("content", window.location.origin + to.path);
     }
});

export default router;
