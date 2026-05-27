(function () {
  const header = document.querySelector("[data-header]");
  const navToggle = document.querySelector("[data-nav-toggle]");
  const nav = document.querySelector("[data-nav]");
  const form = document.querySelector("[data-lead-form]");
  const status = document.querySelector("[data-form-status]");
  const year = document.querySelector("[data-year]");
  const mobileCta = document.querySelector(".mobile-cta");

  if (year) {
    year.textContent = new Date().getFullYear();
  }

  function updateHeader() {
    if (!header) return;
    header.classList.toggle("is-scrolled", window.scrollY > 12);
  }

  function updateMobileCta() {
    if (!mobileCta) return;
    mobileCta.classList.toggle("is-visible", window.scrollY > 360);
  }

  updateHeader();
  updateMobileCta();
  window.addEventListener("scroll", updateHeader, { passive: true });
  window.addEventListener("scroll", updateMobileCta, { passive: true });

  if (header && navToggle && nav) {
    navToggle.addEventListener("click", () => {
      const isOpen = header.classList.toggle("is-open");
      document.body.classList.toggle("nav-open", isOpen);
      navToggle.setAttribute("aria-expanded", String(isOpen));
    });

    nav.addEventListener("click", (event) => {
      if (event.target instanceof HTMLAnchorElement) {
        header.classList.remove("is-open");
        document.body.classList.remove("nav-open");
        navToggle.setAttribute("aria-expanded", "false");
      }
    });
  }

  function setStatus(message, type) {
    if (!status) return;
    status.textContent = message;
    status.classList.remove("is-success", "is-error");
    if (type) {
      status.classList.add(type === "success" ? "is-success" : "is-error");
    }
  }

  function normalizePhone(value) {
    return value.replace(/[^\d+]/g, "");
  }

  function validateForm(formElement) {
    const name = formElement.elements.name.value.trim();
    const phone = formElement.elements.phone.value.trim();
    const comment = formElement.elements.comment.value.trim();
    const consentPersonal = formElement.elements.consent_personal;
    const consentPolicy = formElement.elements.consent_policy;
    const digits = phone.replace(/\D/g, "");

    if (name.length < 2) {
      return "Укажите имя, чтобы мастер понял, к кому обратиться.";
    }

    if (!/^[а-яёa-z\s-]+$/iu.test(name)) {
      return "В имени оставьте только буквы, пробел или дефис.";
    }

    if (digits.length < 10 || digits.length > 15 || normalizePhone(phone).length < 10) {
      return "Укажите телефон для связи, например +7 900 000-00-00.";
    }

    if (comment.length > 1000) {
      return "Комментарий слишком длинный. Сократите его до 1000 символов.";
    }

    if (!consentPersonal.checked || !consentPolicy.checked) {
      return "Отметьте согласие на обработку персональных данных и политику обработки персональных данных.";
    }

    return "";
  }

  if (form && status) {
    form.addEventListener("submit", async (event) => {
      event.preventDefault();

      const validationError = validateForm(form);
      if (validationError) {
        setStatus(validationError, "error");
        return;
      }

      const submitButton = form.querySelector("button[type='submit']");
      const formData = new FormData(form);

      setStatus("Отправляем заявку мастеру...", "");
      if (submitButton) {
        submitButton.disabled = true;
        submitButton.textContent = "Отправляем заявку...";
      }

      try {
        const response = await fetch(form.action, {
          method: "POST",
          body: formData,
          headers: {
            Accept: "application/json"
          }
        });

        const result = await response.json().catch(() => ({}));

        if (!response.ok || !result.ok) {
          throw new Error(result.message || "Не удалось отправить заявку. Позвоните мастеру напрямую.");
        }

        form.reset();
        setStatus(result.message || "Заявка отправлена. Мастер свяжется с вами, чтобы уточнить стоимость и время.", "success");
      } catch (error) {
        setStatus(error.message || "Не удалось отправить заявку. Позвоните мастеру напрямую.", "error");
      } finally {
        if (submitButton) {
          submitButton.disabled = false;
          submitButton.textContent = "Записаться на шиномонтаж";
        }
      }
    });
  }
})();
