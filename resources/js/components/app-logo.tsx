export default function AppLogo() {
    return (
        <>
            <img
                src="/mixasian-logo.png"
                alt="Mixasian Social Media"
                className="max-h-8 w-[145px] max-w-full object-contain group-data-[collapsible=icon]:hidden"
            />
            <span className="hidden w-8 shrink-0 overflow-hidden group-data-[collapsible=icon]:block">
                <img
                    src="/mixasian-logo.png"
                    alt="Mixasian"
                    className="h-auto w-[88px] max-w-none"
                />
            </span>
        </>
    );
}
