import i18n from 'i18next';
import { initReactI18next } from 'react-i18next';
import uz from './locales/uz';

// Yangi til qo‘shish: locales/ru/index.ts yarating va resources’ga qo‘shing.
void i18n.use(initReactI18next).init({
  resources: { uz: { translation: uz } },
  lng: 'uz',
  fallbackLng: 'uz',
  interpolation: { escapeValue: false },
  returnNull: false,
});

export default i18n;
