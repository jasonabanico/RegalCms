import { ApolloClient, InMemoryCache, createHttpLink, ApolloLink } from "@apollo/client";
import { setContext } from "@apollo/client/link/context";
import { onError } from "@apollo/client/link/error";

// Get GraphQL endpoint from environment variable
const graphqlUrl = import.meta.env.VITE_GRAPHQL_URL || "http://localhost:8000/graphql";

// HTTP link for GraphQL endpoint
const httpLink = createHttpLink({
    uri: graphqlUrl,
});

// Auth link for injecting authentication token
const authLink = setContext((_, { headers }) => {
    const token = localStorage.getItem('auth_token');

    return {
        headers: {
            ...headers,
            ...(token ? { authorization: `Bearer ${token}` } : {}),
        },
    };
});

// Error handling link
const errorLink = onError(({ graphQLErrors, networkError }) => {
    if (graphQLErrors) {
        graphQLErrors.forEach(({ message, locations, path, extensions }) => {
            console.error(
                `[GraphQL error]: Message: ${message}, Location: ${locations}, Path: ${path}`
            );

            // Handle specific error codes
            switch (extensions?.code) {
                case 'NOT_FOUND':
                    console.warn('Resource not found:', message);
                    break;
                case 'VALIDATION_ERROR':
                    console.warn('Validation error:', message);
                    break;
                case 'AUTH_NOT_AUTHENTICATED':
                    // Handle authentication error - redirect to login
                    console.warn('Authentication required');
                    break;
                default:
                    break;
            }
        });
    }

    if (networkError) {
        console.error(`[Network error]: ${networkError}`);
    }
});

export const apolloClient = new ApolloClient({
    link: ApolloLink.from([errorLink, authLink, httpLink]),
    cache: new InMemoryCache(),
    defaultOptions: {
        watchQuery: {
            fetchPolicy: 'cache-and-network',
            errorPolicy: 'all',
        },
        query: {
            fetchPolicy: 'network-only',
            errorPolicy: 'all',
        },
        mutate: {
            errorPolicy: 'all',
        },
    },
});
