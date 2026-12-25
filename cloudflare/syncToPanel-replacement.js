// Replace the existing syncToPanel function in the Cloudflare Worker with this version.
// Keep BOT_API_SECRET in Worker secrets. PANEL Service Binding is no longer used by this function.

async function syncToPanel(env, data) {
  if (!env.BOT_API_SECRET) {
    throw new Error("BOT_API_SECRET تنظیم نشده است.");
  }

  const endpoint =
    "https://majidkhatami-lawyer.ir/admin/api.php?route=bot-requests";

  const maxAttempts = 3;
  let lastError;

  for (let attempt = 1; attempt <= maxAttempts; attempt++) {
    try {
      const response = await fetch(endpoint, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          "Authorization": `Bearer ${env.BOT_API_SECRET}`
        },
        body: JSON.stringify(data)
      });

      const raw = await response.text();
      let result = {};

      try {
        result = raw ? JSON.parse(raw) : {};
      } catch {
        result = { raw };
      }

      if (response.ok && result.ok === true) {
        return result;
      }

      const detail = `Panel HTTP ${response.status}: ${raw.slice(0, 1500)}`;
      // Retry transient server errors and rate limiting; do not retry validation/auth errors.
      if (response.status < 500 && response.status !== 429) {
        throw new Error(detail);
      }
      lastError = new Error(detail);
    } catch (error) {
      lastError = error;
      // A direct validation/auth error is not made better by repeating the same request.
      if (/Panel HTTP 4(?!29)\d\d:/.test(String(error?.message || ""))) {
        throw error;
      }
    }

    if (attempt < maxAttempts) {
      await new Promise(resolve => setTimeout(resolve, attempt * 700));
    }
  }

  throw lastError || new Error("ارسال اطلاعات به پنل پس از چند تلاش ناموفق بود.");
}
