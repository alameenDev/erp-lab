<script setup>
import { ref, computed } from "vue";
import PublicHeader from '../welcome/PublicHeader.vue';
import { lang, tr, signIn, register } from '../welcome/locale';
import { useRouter } from "vue-router";
import { $http } from "@/plugins/axios";
import { publicText as t } from "./publicText";
import { useAuthStore } from "@/store/modules/auth";

const router = useRouter();
const authStore = useAuthStore();

const form = ref({
  name: "",
  email: "",
  password: "",
  confirmPassword: "",
  phone: "",
  address: "",
  role_id: 2, // Lab role
});

const showPassword = ref(false);
const showConfirmPassword = ref(false);
const isLoading = ref(false);
const errorMessage = ref("");
const acceptTerms = ref(false);

const passwordsMatch = computed(() => {
  return form.value.password === form.value.confirmPassword;
});

const passwordStrength = computed(() => {
  const password = form.value.password;
  if (!password) return { score: 0, label: "", color: "" };

  let score = 0;
  if (password.length >= 8) score++;
  if (password.length >= 12) score++;
  if (/[a-zA-Z]/.test(password) && /\d/.test(password)) score++;

  if (score <= 1) return { score, label: t("weak") || "Weak", color: "bg-danger-500", text: "text-danger-600" };
  if (score === 2) return { score, label: t("medium") || "Medium", color: "bg-warning-500", text: "text-warning-600" };
  return { score, label: t("strong") || "Strong", color: "bg-success-500", text: "text-success-600" };
});

const submit = async (e) => {
  e.preventDefault();
  if (isLoading.value) return;
  errorMessage.value = "";

  if (!passwordsMatch.value) {
    errorMessage.value = t("passwords_not_match") || "Passwords do not match";
    return;
  }

  if (!acceptTerms.value) {
    errorMessage.value = t("accept_terms_required") || "Please accept the terms and conditions";
    return;
  }

  isLoading.value = true;
  try {
    const { data } = await $http.post("/user/register", {
      name: form.value.name,
      email: form.value.email,
      password: form.value.password,
      phone: form.value.phone,
      address: form.value.address,
      role_id: form.value.role_id,
    }, { inlineValidation: true });

    // Auto-login: Store token and user data
    if (data.token && data.user) {
      localStorage.setItem("token", data.token);
      localStorage.setItem("user", JSON.stringify(data.user));

      // Handle permissions
      if (data.user?.roles?.[0]?.permissions) {
        const allPermissions = data.user.roles.flatMap(role =>
          role.permissions.map(p => p.name)
        );
        authStore.rolePermissions = allPermissions;
        localStorage.setItem("rolePermissions", JSON.stringify(allPermissions));
      }

      // Navigate based on role
      let targetRoute = "/dashboard";
      if (data.user.role_id == 2) {
        targetRoute = "/dashboard"; // Lab role
      } else if (data.user.role_id == 4) {
        targetRoute = "/patients";
      } else if (data.user.role_id == 6) {
        targetRoute = "/invoices";
      }

      await router.push(targetRoute);
    } else {
      errorMessage.value = t("registration_error");
    }
  } catch (error) {
    const data = error.response?.data;
    errorMessage.value = Object.values(data?.errors || {}).flat()[0] || data?.message || t("registration_error");
  } finally {
    isLoading.value = false;
  }
};
</script>

<template>
  <div class="dl-site" :lang="lang" :dir="lang === 'en' ? 'ltr' : 'rtl'">
    <PublicHeader>
      <template #action>
        <RouterLink class="dl-btn dark" to="/login">{{ signIn }} <i class="pi pi-sign-in dl-arrow"></i></RouterLink>
      </template>
    </PublicHeader>
    <main>
      <form class="dl-rise" @submit="submit">
        <RouterLink class="dl-link" to="/"><i class="pi pi-arrow-left dl-arrow"></i>{{ tr('الرئيسية','Home','سەرەکی') }}</RouterLink>
        <h1>{{ register }}</h1>
        <p>{{ tr('استخدم بريداً يمكنك الوصول إليه لتسجيل الدخول واستعادة كلمة المرور.',
          'Use an email you have access to for sign-in and password recovery.',
          'ئیمەیلێک بەکاربهێنە کە دەستت پێی بگات بۆ چوونەژوورەوە و گەڕاندنەوەی وشەی نهێنی.') }}</p>
        <div class="fields">
          <label>{{ t('lab_name') }}
            <input class="dl-input" v-model.trim="form.name" required maxlength="255" autocomplete="organization">
          </label>
          <label>{{ t('email') }}
            <input class="dl-input" v-model.trim="form.email" type="email" dir="ltr" required maxlength="255" autocomplete="email" placeholder="name@lab.com">
          </label>
          <label>{{ t('password') }}
            <span>
              <input class="dl-input" :type="showPassword ? 'text' : 'password'" v-model="form.password" required
                minlength="8" autocomplete="new-password" dir="ltr" aria-describedby="length">
              <button type="button" :aria-pressed="showPassword" :aria-label="tr('إظهار كلمة المرور','Show password','پیشاندانی وشەی نهێنی')" @click="showPassword = !showPassword">
                <i class="pi" :class="showPassword ? 'pi-eye-slash' : 'pi-eye'"></i>
              </button>
            </span>
            <small id="length">{{ tr('٨ أحرف على الأقل','At least 8 characters','لانی کەم ٨ پیت') }}
              <b v-if="form.password" :class="passwordStrength.text"> · {{ passwordStrength.label }}</b>
            </small>
          </label>
          <label>{{ t('confirm_password') }}
            <span>
              <input class="dl-input" :type="showConfirmPassword ? 'text' : 'password'" v-model="form.confirmPassword"
                required autocomplete="new-password" dir="ltr">
              <button type="button" :aria-pressed="showConfirmPassword" :aria-label="tr('إظهار تأكيد كلمة المرور','Show confirmation','پیشاندانی دووپاتکردنەوە')" @click="showConfirmPassword = !showConfirmPassword">
                <i class="pi" :class="showConfirmPassword ? 'pi-eye-slash' : 'pi-eye'"></i>
              </button>
            </span>
            <small v-if="form.confirmPassword && !passwordsMatch" role="alert">{{ t('passwords_not_match') }}</small>
          </label>
        </div>
        <details>
          <summary>{{ tr('الهاتف والعنوان (اختياري)','Phone and address (optional)','تەلەفۆن و ناونیشان (ئیختیاری)') }}</summary>
          <div class="fields">
            <label>{{ t('phone') }}
              <input class="dl-input" v-model.trim="form.phone" type="tel" autocomplete="tel" maxlength="255" dir="ltr">
            </label>
            <label>{{ t('address') }}
              <input class="dl-input" v-model.trim="form.address" maxlength="255" autocomplete="street-address">
            </label>
          </div>
        </details>
        <label class="terms">
          <input type="checkbox" v-model="acceptTerms" required>
          {{ t('accept_terms_text') }} {{ t('terms_of_service') }} {{ t('and') }} {{ t('privacy_policy') }}
        </label>
        <p role="alert" v-if="errorMessage">{{ errorMessage }}</p>
        <button type="submit" :disabled="isLoading || !passwordsMatch || !acceptTerms" class="dl-btn main">
          {{ isLoading ? t('creating_account') : t('create_account') }}
          <i class="pi" :class="isLoading ? 'pi-spinner pi-spin' : 'pi-arrow-right dl-arrow'"></i>
        </button>
      </form>
    </main>
  </div>
</template>

<style scoped>
main { display:grid; place-items:center; padding:40px 5%; min-height:calc(100dvh - 83px); background:radial-gradient(ellipse at 80% 65%,#d0f5ef,transparent 69%),#f0f7fc }
form { width:min(100%,760px); padding:clamp(20px,4vw,45px); border-radius:26px; background:white; box-shadow:0 26px 65px #13374818 }
h1 { font-weight:900; font-size:clamp(25px,4vw,34px); margin-top:14px }
p,small { color:var(--muted) }
.fields { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:18px; margin-block:22px }
.fields label { font-weight:700 }
.dl-input { margin-top:6px; font-weight:400 }
.fields span { display:block; position:relative }
span input { padding-right:48px }
span button { position:absolute; top:6px; right:0; width:48px; bottom:0; color:var(--muted) }
details { border-block:1px solid var(--line); padding-block:14px }
summary { font-weight:700; color:var(--teal) }
.terms { display:flex; align-items:center; gap:10px; cursor:pointer; margin-block:22px }
.terms input { color:var(--teal); border-radius:4px }
[role=alert] { color:#ad1938; margin-bottom:12px }
.dl-btn.main { width:100% }
@media(max-width:640px) {
  main { padding:20px 4% }
  .fields { grid-template-columns:100%; gap:12px }
}
</style>
