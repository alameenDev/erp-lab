<script setup>
import { ref, computed, watch } from "vue";
import { storeToRefs } from "pinia";
import { useAuthStore } from "@/store/modules/auth";
import { useUsersStore } from "@/store/modules/users";
import { publicText as t } from "./publicText";
import { useRoute } from 'vue-router';
import PublicHeader from '../welcome/PublicHeader.vue';
import { lang, tr, signIn, register, portals, patientAccess } from '../welcome/locale';
import AuthCodeModal from "../users/components/authCodeModal.vue";

const authStore = useAuthStore();
const usersStore = useUsersStore();

const email = ref("");
const password = ref("");
const showPassword = ref(false);
const isLoading = ref(false);
const errorMessage = ref("");
const subscriptionExpired = ref(false);
const salesPhone = ref("");
const { codeDialog, record } = storeToRefs(usersStore);
const route = useRoute();
const patientHelp = ref(false);
const active = computed(() => route.path.startsWith('/owner-portal')
  ? 'owner'
  : ['doctor', 'referral'].includes(route.query.portal) ? route.query.portal : 'lab');
const portal = computed(() => portals.find(option => option.id === active.value));
const emailField = ref(null);
watch(active, () => {
  errorMessage.value = "";
  subscriptionExpired.value = false;
  patientHelp.value = false;
  password.value = "";
  emailField.value?.focus();
});

const submit = async (e) => {
  e.preventDefault();
  if (isLoading.value) return;
  errorMessage.value = "";
  isLoading.value = true;
  try {
    await authStore.login({ email: email.value, password: password.value });
  } catch (error) {
    const resData = error.response?.data;
    if (resData?.subscription_expired) {
      subscriptionExpired.value = true;
      salesPhone.value = resData.sales_phone || "07838334835";
      errorMessage.value = resData.message;
    } else {
      subscriptionExpired.value = false;
      errorMessage.value = resData?.message === "Invalid credentials"
        ? t("login_error")
        : resData?.message || error.message || t("login_error");
    }
  } finally {
    isLoading.value = false;
  }
};

const forgetPassword = async () => {
  if (globalThis.window?.digitalLabDesktop) { errorMessage.value = 'استعادة كلمة السر بالبريد تحتاج خدمة بريد مستقلة. يمكن لحساب المدير تعديل كلمة سر حساب المختبر والمستخدمين من إدارة الحسابات.'; return; }
  if (isLoading.value) return;
  if (!emailField.value.reportValidity()) {
    errorMessage.value = t("please_enter_email") || "Please enter your email";
    return;
  }
  errorMessage.value = "";
  record.value.email = email.value;
  isLoading.value = true;
  try {
    await usersStore.forget_password();
    codeDialog.value = true;
  } catch (error) {
    errorMessage.value = error.response?.data?.message || error.message || t("forget_password_error") || "Failed to send reset email.";
  } finally {
    isLoading.value = false;
  }
};
</script>

<template>
  <div class="dl-site" :lang="lang" :dir="lang === 'en' ? 'ltr' : 'rtl'">
    <PublicHeader>
      <template #action>
        <RouterLink class="dl-btn" to="/"><i class="pi pi-arrow-left dl-arrow"></i>{{ tr('الرئيسية','Home','سەرەکی') }}</RouterLink>
      </template>
    </PublicHeader>
    <main class="dl-access">
      <div class="dl-login dl-rise">
        <div class="portals">
          <span class="dl-kicker">{{ tr('بوابات النظام','Workspaces','پۆرتاڵەکان') }}</span>
          <h1>{{ tr('أين تريد الدخول؟','Which workspace?','بۆ کوێ دەچیت؟') }}</h1>
          <div class="options">
            <template v-for="item in portals" :key="item.id">
              <RouterLink v-if="item.to" :to="active === item.id ? route.fullPath : item.to" custom v-slot="{ href, navigate }">
                <a :href="href" :aria-current="active === item.id ? 'page' : undefined"
                  :data-portal="item.id" @click="patientHelp = false; navigate($event)">
                  <i :class="'pi pi-'+item.icon"></i>{{ item.title }}
                  <i class="pi" :class="active === item.id ? 'pi-check-circle' : 'pi-arrow-right dl-arrow'"></i>
                </a>
              </RouterLink>
              <button v-else :aria-expanded="patientHelp" aria-controls="patient-help" @click="patientHelp = !patientHelp">
                <i :class="'pi pi-'+item.icon"></i>{{ item.title }}<i class="pi pi-info-circle"></i>
              </button>
            </template>
          </div>
          <p v-show="patientHelp" id="patient-help">{{ patientAccess }}</p>
        </div>
        <form @submit="submit" :aria-busy="isLoading">
          <span class="dl-kicker" aria-live="polite">{{ portal.title }}</span>
          <h2>{{ signIn }}</h2>
          <p>{{ tr('أدخل بيانات حسابك لفتح الصفحات المتاحة لك حسب صلاحياتك.',
            'Enter your account details to open the pages available to your role.',
            'بەپێی دەسەڵاتت بۆ کردنەوەی پەڕەکان زانیاریی هەژمارەکەت بنووسە.') }}</p>
          <div v-if="errorMessage" role="alert">
            {{ errorMessage }}
            <a v-if="subscriptionExpired" :href="'tel:' + salesPhone" dir="ltr">{{ salesPhone }}</a>
          </div>
          <label for="dl-email">{{ t('email') }}</label>
          <input id="dl-email" ref="emailField" v-model.trim="email" type="email" autocomplete="username" name="email"
            class="dl-input" dir="ltr" required placeholder="name@lab.com">
          <label for="dl-password">{{ t('password') }}</label>
          <div class="secret">
            <input id="dl-password" v-model="password" :type="showPassword ? 'text' : 'password'" class="dl-input"
              dir="ltr" name="password" required autocomplete="current-password" placeholder="••••••••">
            <button type="button" :aria-label="tr('إظهار كلمة المرور','Show password','پیشاندانی وشەی نهێنی')"
              :aria-pressed="showPassword" @click="showPassword = !showPassword">
              <i class="pi" :class="showPassword ? 'pi-eye-slash' : 'pi-eye'"></i>
            </button>
          </div>
          <button type="button" class="dl-link reset" :disabled="isLoading" @click="forgetPassword">{{ t('forget_password') }}</button>
          <button type="submit" :disabled="isLoading" class="dl-btn main">
            {{ isLoading ? t('loading') : signIn }}
            <i class="pi" :class="isLoading ? 'pi-spinner pi-spin' : 'pi-arrow-right dl-arrow'"></i>
          </button>
          <RouterLink class="dl-link signup" to="/register">{{ register }}</RouterLink>
        </form>
      </div>
    </main>
    <AuthCodeModal :isReset="true" />
  </div>
</template>

<style scoped>
.dl-access { min-height:calc(100dvh - 83px); display:grid; place-items:center; background:radial-gradient(ellipse at 80% 65%,#d0f5ef,transparent 69%),#f0f7fc; padding:48px 5% }
.dl-login { display:grid; grid-template-columns:.93fr 1.07fr; width:min(100%,940px); background:white; border-radius:28px; box-shadow:0 26px 65px #13374818; overflow:hidden }
.portals,form { padding:clamp(30px,4vw,52px) }
.portals { background:radial-gradient(ellipse at 20% 100%,#0a6069,transparent 65%),#0c2846; color:white }
.portals .dl-kicker { color:#75e5d9 }
h1,h2 { font-size:32px; font-weight:900; line-height:1.3 }
.options { display:grid; gap:8px; margin:24px 0 10px }
.options > * { display:flex; align-items:center; gap:14px; padding:13px 16px; font-weight:700; border:1px solid #ffffff29; border-radius:14px; transition:background .2s }
.options > *:hover { background:#ffffff14 }
.options > a[aria-current] { background:white; color:var(--teal) }
.options i:last-child { margin-inline-start:auto }
.portals p { font-size:15px; color:#dafaf7 }
form p { color:var(--muted); margin-block:10px 20px }
label { display:block; font-weight:700; margin:16px 0 6px }
.secret { position:relative }
.secret input { padding-right:52px }
.secret button { position:absolute; top:0; right:0; width:50px; height:100%; color:var(--muted) }
[role=alert] { padding:12px; color:#a22034; border-radius:10px; background:#fff2f1 }
[role=alert] a { display:block; text-decoration:underline }
.reset { font-size:15px; margin-block:14px 20px }
form .dl-btn,.signup { width:100% }
.signup { margin-top:24px }
@media(max-width:760px){
  .dl-access { padding:22px 4% }
  .dl-login { grid-template-columns:100%; max-width:490px }
  .portals,form { padding:20px }
  .options { grid-template-columns:1fr 1fr; gap:6px; margin:12px 0 0 }
  .options > * { padding:9px 8px; font-size:14px; gap:8px; border-radius:9px }
  .options i:last-child,.dl-kicker { display:none }
  h1 { font-size:20px }
  h2 { font-size:24px }
  form p { margin-block:5px 8px; font-size:15px }
  .portals p { margin-top:12px }
}
</style>
