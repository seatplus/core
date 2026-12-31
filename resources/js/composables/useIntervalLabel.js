import { useTranslations } from "@/composables/useTranslations";

/** Translates a description of config/web.cronExpressions.php; an installation can add more. */
export function useIntervalLabel() {
    const { trans } = useTranslations();

    return (description) => ({
        "every minute": trans("every minute"),
        "every five minutes": trans("every five minutes"),
        "every 15 minutes": trans("every 15 minutes"),
        "every 30 minutes": trans("every 30 minutes"),
        "every hour": trans("every hour"),
        "every two hours": trans("every two hours"),
        "every three hours": trans("every three hours"),
        "daily at 12am": trans("daily at 12am"),
        "daily at 1am": trans("daily at 1am"),
        monthly: trans("monthly"),
    }[description] ?? trans(description));
}
