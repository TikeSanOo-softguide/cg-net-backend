type Translate = (key: string) => string;

export const CG_NET_NETWORK_NAME_MAX_LENGTH = 100;

export function validateCgNetNetworkName(
    value: string | null,
    language: 'en' | 'my' | 'zh',
    t: Translate,
): string | undefined {
    if (value !== null && value.trim().length > CG_NET_NETWORK_NAME_MAX_LENGTH) {
        return t(`packages.cg_net_catalog.name_${language}_max`);
    }

    return undefined;
}
