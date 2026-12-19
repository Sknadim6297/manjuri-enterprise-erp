import { Ziggy as GeneratedZiggy } from '../ziggy';

const Ziggy = {
  ...GeneratedZiggy,
  routes: { ...(GeneratedZiggy.routes || {}) },
};

if (typeof window !== 'undefined' && typeof window.Ziggy !== 'undefined') {
  Object.assign(Ziggy.routes, window.Ziggy.routes);
}

Object.assign(Ziggy.routes, {
  'purchase-bills.invoice.view': {
    uri: 'purchase-bills/{purchase_bill}/invoice/view',
    methods: ['GET', 'HEAD'],
    parameters: ['purchase_bill'],
  },
  'purchase-bills.invoice.download': {
    uri: 'purchase-bills/{purchase_bill}/invoice/download',
    methods: ['GET', 'HEAD'],
    parameters: ['purchase_bill'],
  },
});

const buildPathRegex = (uri) => {
  const escaped = uri.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  const withParams = escaped.replace(/\\\{[^}]+\\\}/g, '[^/]+');
  return new RegExp(`^/${withParams}$`);
};

const resolveCurrentRouteName = () => {
  if (typeof window === 'undefined' || !window.location) {
    return null;
  }

  const currentPath = window.location.pathname;
  const routeEntries = Object.entries(Ziggy.routes || {});

  for (const [name, config] of routeEntries) {
    const uri = config?.uri || '';
    const normalizedUri = uri.startsWith('/') ? uri.slice(1) : uri;
    const regex = buildPathRegex(normalizedUri);

    if (regex.test(currentPath)) {
      return name;
    }
  }

  return null;
};

const route = function (name, params = {}, absolute = false) {
  if (typeof name === 'undefined') {
    return {
      current: function (pattern) {
        if (!pattern) return false;
        const currentRouteName = resolveCurrentRouteName();
        if (!currentRouteName) return false;

        if (pattern.includes('*')) {
          const regexPattern = pattern
            .replace(/\./g, '\\.')
            .replace(/\*/g, '.*');
          return new RegExp(`^${regexPattern}$`).test(currentRouteName);
        }

        return currentRouteName === pattern;
      },
    };
  }

  if (!Ziggy.routes || !Ziggy.routes[name]) {
    console.warn(`Route '${name}' not found.`);
    return '/' + name;
  }

  const routeData = Ziggy.routes[name];
  let uri = routeData.uri;

  let normalizedParams = params;
  if (routeData.parameters && Array.isArray(routeData.parameters) && routeData.parameters.length > 0) {
    if (normalizedParams === null || typeof normalizedParams === 'undefined') {
      normalizedParams = {};
    } else if (typeof normalizedParams !== 'object' || Array.isArray(normalizedParams)) {
      normalizedParams = {
        [routeData.parameters[0]]: normalizedParams,
      };
    }
  }

  if (routeData.parameters && Array.isArray(routeData.parameters)) {
    routeData.parameters.forEach((param) => {
      const boundKey = routeData.bindings ? routeData.bindings[param] : param;
      const value = normalizedParams[param] ?? normalizedParams[boundKey] ?? '';
      uri = uri.replace(`{${param}}`, value);
    });
  }

  const path = uri.startsWith('/') ? uri : '/' + uri;

  if (!absolute) {
    return path;
  }

  const protocol = Ziggy.https ? 'https' : 'http';
  const host = Ziggy.host || (typeof window !== 'undefined' ? window.location.host : 'localhost');
  return `${protocol}://${host}${path}`;
};

export { Ziggy, route };
