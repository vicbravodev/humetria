/**
 * The text of a tab: the title of the page and then the brand ("Empleados - Humetría"). A title that already starts with
 * the brand (the home's) is the whole title. The same rule is in app/Http/DocumentTitle.php, for the titles PHP prints.
 */
export function documentTitle(title: string, brand: string): string {
    if (title === '') {
        return brand;
    }

    return title.startsWith(brand) ? title : `${title} - ${brand}`;
}

/** The name of the company of a page's props (its `brand`), or null on a page of no company. */
function companyOf(props: unknown): string | null {
    if (typeof props !== 'object' || props === null || !('brand' in props)) {
        return null;
    }

    const brand = props.brand;

    return typeof brand === 'object' &&
        brand !== null &&
        'name' in brand &&
        typeof brand.name === 'string'
        ? brand.name
        : null;
}

/**
 * The text of the tab of a page: inside a company, the title and then the company («Asistencia · Acme»), so the tab and a
 * document saved as PDF are the company's; on a page of no company, and on a public page made for search engines (it
 * carries `seo`, and its title is what Google reads), the app's name as before. A title that already starts or ends with
 * the company («Entra a Acme», «Planta Norte · Acme») is the whole title.
 */
export function pageTitle(title: string, props: unknown, app: string): string {
    const company = companyOf(props);
    const searchable =
        typeof props === 'object' && props !== null && 'seo' in props;

    if (company === null || searchable) {
        return documentTitle(title, app);
    }

    if (title === '') {
        return company;
    }

    return title.startsWith(company) || title.endsWith(company)
        ? title
        : `${title} · ${company}`;
}
